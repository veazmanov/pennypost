<?php

namespace App\Http\Controllers;


use App\Models\Message;
use App\Models\User;
use App\Support\LetterExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class MessageController extends Controller
{
    /** Include addressed drafts only for their author, without counting them as sent. */
    public function index(Request $request): View
    {
        $userId = $request->user()->id;

        $messages = Message::query()
            ->whereNull('journal_date')
            ->where(function ($query) use ($request, $userId) {
                $query->where(fn ($letters) => $letters->visibleTo($userId))
                    ->orWhere(fn ($drafts) => $drafts->drafts()->where('sender_id', $userId)
                        ->whereNotNull('recipient_id')
                        ->when($request->user()->journal_enabled, fn ($q) => $q->where('recipient_id', '!=', $userId)));
            })
            ->with(['sender', 'recipient'])
            ->orderByRaw('COALESCE(sent_at, updated_at) DESC')
            ->get(['id', 'sender_id', 'recipient_id', 'is_draft', 'sent_at', 'delivered_at', 'read_at']);

        // Because $messages is already sorted newest-first, the first
        // message groupBy() encounters for each "other person" key is
        // necessarily that thread's most recent letter — so the groups
        // come out in the right order for free.
        $correspondences = $messages
            ->groupBy(fn (Message $m) => $m->sender_id === $userId ? $m->recipient_id : $m->sender_id)
            ->map(function ($thread) use ($userId) {
                $latest = $thread->first();

                return (object) [
                    'person' => $latest->sender_id === $userId ? $latest->recipient : $latest->sender,
                    'letterCount' => $thread->where('is_draft', false)->count(),
                    'draftCount' => $thread->where('is_draft', true)->count(),
                    'hasUnread' => $thread->contains(fn (Message $m) => $m->isUnreadBy($userId)),
                ];
            })
            ->values();

        $drafts = $request->user()
            ->sentMessages()
            ->drafts()
            ->count();

        return view('correspondence.index', [
            'correspondences' => $correspondences,
            'draftCount' => $drafts,
        ]);
    }

    /** Keep private drafts separate from post, date navigation and read receipts. */
    public function show(Request $request, User $person): View|RedirectResponse
    {
        if ($request->user()->journal_enabled && $person->is($request->user())) {
            return to_route('journal.index');
        }

        $userId = $request->user()->id;

        $letters = Message::query()
            ->visibleTo($userId)
            ->whereNull('journal_date')
            ->between($userId, $person)
            ->orderByDesc('sent_at')
            ->get();

        // Opening the thread reads everything in it. The letters already loaded
        // keep their old read_at, so this page can still show which ones were new.
        $unreadIds = $letters->filter(fn (Message $m) => $m->isUnreadBy($userId))->modelKeys();
        if ($unreadIds !== []) {
            Message::whereKey($unreadIds)->update(['read_at' => now()]);
        }

        return view('correspondence.show', [
            'person' => $person,
            'letters' => $letters,
            'drafts' => $request->user()->sentMessages()->drafts()
                ->where('recipient_id', $person->id)->latest('updated_at')->get(),
        ]);
    }

    public function drafts(Request $request): View
    {
        $drafts = $request->user()
            ->sentMessages()
            ->drafts()
            ->with('recipient')
            ->latest('updated_at')
            ->paginate(15);

        return view('messages.drafts', ['drafts' => $drafts]);
    }

    public function create(Request $request): View
    {
        return view('messages.create', [
            'letter' => new Message,
            'nextBatch' => Message::nextBatchFor(),
            'backTo' => $request->filled('to_id') ? User::find($request->integer('to_id')) : null,
        ]);
    }

    public function edit(Request $request, Message $message): View
    {
        abort_unless(
            $message->sender_id === $request->user()->id && $message->is_draft,
            404
        );

        return view('messages.create', [
            'letter' => $message,
            'nextBatch' => Message::nextBatchFor(),
            'backTo' => $message->recipient,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Message(['sender_id' => $request->user()->id]));
    }

    public function update(Request $request, Message $message): RedirectResponse
    {
        abort_unless(
            $message->sender_id === $request->user()->id && $message->is_draft,
            404
        );

        return $this->save($request, $message);
    }

    public function autosaveStore(Request $request): JsonResponse
    {
        return $this->autosave($request, new Message(['sender_id' => $request->user()->id]));
    }

    public function autosaveUpdate(Request $request, Message $message): JsonResponse
    {
        abort_unless(
            $message->sender_id === $request->user()->id && $message->is_draft,
            404
        );

        return $this->autosave($request, $message);
    }

    public function destroy(Request $request, Message $message): RedirectResponse
    {
        abort_unless(
            $message->sender_id === $request->user()->id && $message->is_draft,
            404
        );

        $message->delete();

        return redirect()->route('messages.drafts')->with('status', 'draft-deleted');
    }

    /**
     * A letter or draft as a PDF or TXT file. Sealed letters follow the
     * same rule as the thread page (visibleTo), so nobody can download a
     * letter before post day that they couldn't read yet; drafts are the
     * sender's alone.
     */
    public function download(Request $request, Message $message, string $format): Response
    {
        $userId = $request->user()->id;

        abort_if($message->journal_date && ! $request->user()->journal_enabled, 404);
        abort_unless(
            $message->is_draft
                ? $message->sender_id === $userId
                : Message::visibleTo($userId)->whereKey($message->id)->exists(),
            404
        );

        return (new LetterExport($message))->download($format);
    }



    /**
     * Saving and sending share one rule: whatever the user typed must end
     * up somewhere they can find it. A draft save never fails over the
     * recipient (a bad one is dropped with a warning), and a send that
     * fails validation is stored as a draft before we bounce them back.
     */
    protected function save(Request $request, Message $message): RedirectResponse
    {
        $intent = $request->input('intent', 'draft');
        abort_unless(in_array($intent, ['draft', 'send'], true), 422);
        $wantsToSend = $intent === 'send';
        $userId = $request->user()->id;
        $wasNew = ! $message->exists;

        $notPennyPostMember = "That doesn't look like a Penny Post member — pick someone from the suggestions.";

        // Blank rows from the "add another link" UI shouldn't count as
        // enclosures, and shouldn't trip url validation either.
        $request->merge([
            'enclosures' => collect($request->input('enclosures', []))
                ->map(fn ($url) => trim((string) $url))
                ->filter()
                ->values()
                ->all(),
        ]);

        // Someone who typed a name but never clicked a suggestion still
        // meant that person — as long as the name is unambiguous.
        $typedName = trim((string) $request->input('recipient_name', ''));
        if (! $request->filled('recipient_id') && $typedName !== '') {
            $request->merge(['recipient_id' => $this->resolveRecipientByName($typedName)?->id]);
        }

        $selfBlocked = ! $request->user()->journal_enabled
            && $request->integer('recipient_id') === $userId;
        $selfWarning = __('Enable your private journal in Preferences to write to yourself.');
        $recipientId = $selfBlocked ? null : $this->validRecipientId($request->input('recipient_id'));

        $enclosureRules = [
            'enclosures' => ['nullable', 'array', 'max:5'],
            'enclosures.*' => ['url', 'max:2048'],
        ];
        $enclosureMessages = [
            'enclosures.*.url' => __('One of those links doesn\'t look right.'),
        ];

        if (! $wantsToSend) {
            $validated = $request->validate([
                'body' => ['nullable', 'string', 'max:'.config('pennypost.max_letter_length')],
                ...$enclosureRules,
            ], [
                'body.max' => __('You have run out of ink.'),
                ...$enclosureMessages,
            ]);

            $this->storeDraft($message, $userId, $recipientId, $validated['body'] ?? '', $validated['enclosures'] ?? []);

            $redirect = redirect()
                ->route('messages.edit', $message)
                ->with('status', 'draft-saved')
                ->with('clearLocalDraft', $this->localDraftKeys($message, $wasNew));

            $askedFor = $request->filled('recipient_id') || $typedName !== '';
            if ($recipientId === null && $askedFor) {
                $redirect->withInput(['recipient_name' => $typedName])
                    ->with('recipientWarning', $selfBlocked ? $selfWarning : ($typedName !== ''
                        ? __("We couldn't find ':name' — pick them from the suggestions.", ['name' => $typedName])
                        : __($notPennyPostMember)));
            }

            return $redirect;
        }

        $validator = Validator::make($request->all(), [
            'recipient_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->whereNull('deleted_at'),
            ],
            'body' => ['required', 'string', 'max:'.config('pennypost.max_letter_length')],
            ...$enclosureRules,
        ], [
            'recipient_id.required' => $typedName !== ''
                ? __("We couldn't find ':name' — pick them from the suggestions.", ['name' => $typedName])
                : $notPennyPostMember,
            'recipient_id.exists' => $notPennyPostMember,
            'body.max' => __('You have run out of ink.'),
            ...$enclosureMessages,
        ]);

        if ($selfBlocked) {
            $validator->after(fn ($validator) => $validator->errors()->add('recipient_id', $selfWarning));
        }

        if ($validator->fails()) {
            // Not sent — but the text must survive even if they close the tab now.
            $body = $request->input('body');
            $this->storeDraft(
                $message,
                $userId,
                $recipientId,
                is_string($body) ? $body : '',
                $this->validEnclosures($request->input('enclosures', [])),
            );

            return redirect()
                ->route('messages.edit', $message)
                ->withErrors($validator)
                ->withInput([...$request->except('_token', 'intent'), 'recipient_id' => $recipientId])
                ->with('status', 'send-failed')
                ->with('clearLocalDraft', $this->localDraftKeys($message, $wasNew));
        }

        $validated = $validator->validated();

        if ($request->user()->journal_enabled && (int) $validated['recipient_id'] === $userId) {
            $message->body = $validated['body'];
            $message->enclosures = $validated['enclosures'] ?? null;
            DB::transaction(fn () => $message->appendToJournal($request->user(), today()->toDateString()));

            return to_route('journal.index')
                ->with('clearLocalDraft', $this->localDraftKeys($message, $wasNew));
        }

        $sealedAt = now();
        $message->sender_id = $userId;
        $message->fill([
            'recipient_id' => $validated['recipient_id'],
            'body' => $validated['body'],
            'enclosures' => ! empty($validated['enclosures']) ? $validated['enclosures'] : null,
            'is_draft' => false,
            'scheduled_for' => Message::nextBatchFor($sealedAt),
            'sent_at' => $sealedAt,
        ])->save();

        return redirect()
            ->route('correspondence.show', $message->recipient)
            ->with('status', 'message-sent')
            ->with('clearLocalDraft', $this->localDraftKeys($message, $wasNew))
            ->with('deliveryDayName', $message->scheduled_for->format('l'))
            ->with('deliveryDayOrdinal', $message->scheduled_for->format('jS'));
    }

    /**
     * The compose page's background save. Lenient on purpose: anything
     * that isn't valid yet (a half-typed link, a name with no match) is
     * left out rather than rejected, so the body always gets through.
     */
    protected function autosave(Request $request, Message $message): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['nullable', 'string', 'max:'.config('pennypost.max_letter_length')],
            'recipient_name' => ['nullable', 'string', 'max:255'],
            'enclosures' => ['nullable', 'array'],
        ], [
            'body.max' => __('You have run out of ink.'),
        ]);

        $body = $validated['body'] ?? '';

        // An untouched compose page shouldn't leave empty drafts behind.
        if (! $message->exists && trim($body) === '') {
            return response()->json(['saved' => false]);
        }

        $userId = $request->user()->id;
        $recipientId = $request->input('recipient_id');
        $typedName = trim((string) ($validated['recipient_name'] ?? ''));
        if (blank($recipientId) && $typedName !== '') {
            $recipientId = $this->resolveRecipientByName($typedName)?->id;
        }

        $this->storeDraft(
            $message,
            $userId,
            ! $request->user()->journal_enabled && (int) $recipientId === $userId
                ? null : $this->validRecipientId($recipientId),
            $body,
            $this->validEnclosures($validated['enclosures'] ?? []),
        );

        return response()->json([
            'saved' => true,
            'id' => $message->id,
            'update_url' => route('messages.update', $message),
            'autosave_url' => route('messages.autosave.update', $message),
            'edit_url' => route('messages.edit', $message),
            'saved_at' => $message->updated_at->toIso8601String(),
        ]);
    }

    protected function storeDraft(Message $message, int $userId, ?int $recipientId, string $body, array $enclosures): void
    {
        $message->sender_id = $userId;
        $message->fill([
            'recipient_id' => $recipientId,
            'body' => $body,
            'enclosures' => ! empty($enclosures) ? $enclosures : null,
            'is_draft' => true,
            'scheduled_for' => null,
            'sent_at' => null,
        ])->save();
    }

    /**
     * An active, onboarded member (yourself included) whose name matches
     * exactly (ignoring case and surrounding spaces). Names aren't unique,
     * so if more than one person matches we don't guess.
     */
    protected function resolveRecipientByName(string $name): ?User
    {
        $matches = User::query()
            ->whereNotNull('name')
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($name))])
            ->limit(2)
            ->get(['id']);

        return $matches->count() === 1 ? $matches->first() : null;
    }

    protected function validRecipientId(mixed $id): ?int
    {
        if (! is_numeric($id)) {
            return null;
        }

        // SoftDeletes keeps deleted members out of this query.
        return User::whereKey((int) $id)->exists() ? (int) $id : null;
    }

    protected function validEnclosures(mixed $urls): array
    {
        return collect(is_array($urls) ? $urls : [])
            ->map(fn ($url) => is_string($url) ? trim($url) : null)
            ->filter(fn ($url) => $url && Validator::make(['url' => $url], ['url' => ['url', 'max:2048']])->passes())
            ->take(5)
            ->values()
            ->all();
    }

    /**
     * The localStorage suffixes the compose page used for this letter,
     * which the next page load clears once the server has the text.
     */
    protected function localDraftKeys(Message $message, bool $wasNew): array
    {
        return $wasNew ? ['new', (string) $message->id] : [(string) $message->id];
    }
}
