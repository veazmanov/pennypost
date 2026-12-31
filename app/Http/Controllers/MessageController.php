<?php

namespace App\Http\Controllers;

use App\Actions\SaveDraft;
use App\Actions\SealLetter;
use App\Models\Circular;
use App\Models\Message;
use App\Models\User;
use App\Support\LetterExport;
use App\Support\LetterRecipient;
use App\Support\LetterRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class MessageController extends Controller
{
    public function __construct(
        private SaveDraft $saveDraft,
        private SealLetter $sealLetter,
    ) {}

    public function drafts(Request $request): View
    {
        $drafts = $request->user()
            ->sentMessages()
            ->drafts()
            ->with(['recipient', 'circular'])
            ->latest('updated_at')
            ->paginate(config('pennypost.drafts_per_page'));

        return view('messages.drafts', ['drafts' => $drafts]);
    }

    public function create(Request $request): View
    {
        return $this->compose(
            new Message,
            $request->filled('to_id') ? User::find($request->integer('to_id')) : null,
            $request->filled('circular') ? $request->user()->circulars()->find($request->integer('circular')) : null,
        );
    }

    public function edit(Request $request, Message $message): View
    {
        Gate::authorize('update', $message);

        return $this->compose(
            $message,
            $message->recipient,
            $message->circular_id ? $request->user()->circulars()->find($message->circular_id) : null,
        );
    }

    private function compose(Message $letter, ?User $person, ?Circular $circular): View
    {
        return view('messages.create', [
            'letter' => $letter,
            'nextBatch' => Message::nextBatchFor(),
            'person' => $circular ? null : $person,
            'circular' => $circular,
            'backUrl' => match (true) {
                $circular !== null => route('circulars.show', $circular),
                $person !== null => route('correspondence.show', $person),
                default => null,
            },
            // A draft to a circular its writer has since left.
            'leftCircular' => $circular ? null : $letter->circular,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Message(['sender_id' => $request->user()->id]));
    }

    public function update(Request $request, Message $message): RedirectResponse
    {
        Gate::authorize('update', $message);

        return $this->save($request, $message);
    }

    public function autosaveStore(Request $request): JsonResponse
    {
        return $this->autosave($request, new Message(['sender_id' => $request->user()->id]));
    }

    public function autosaveUpdate(Request $request, Message $message): JsonResponse
    {
        Gate::authorize('update', $message);

        return $this->autosave($request, $message);
    }

    public function destroy(Message $message): RedirectResponse
    {
        Gate::authorize('delete', $message);

        $message->delete();

        return redirect()->route('messages.drafts')->with('status', 'draft-deleted');
    }

    public function download(Message $message, string $format): Response
    {
        Gate::authorize('download', $message);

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
        $recipient = LetterRecipient::resolve($request->user(), $request->input('recipient_id'), $request->input('circular_id'), $typedName);
        $request->merge(['recipient_id' => $recipient->id, 'circular_id' => $recipient->circularId]);
        if ($recipient->circularRefused) {
            // Left in the form, the circular's name could match a person on the next save.
            $request->merge(['recipient_name' => '']);
        }
        $selfBlocked = $recipient->blockedSelf();
        $selfWarning = __('Enable your private journal in Preferences to write to yourself.');
        $missingRecipient = match (true) {
            $recipient->circularRefused => __("You're not in that circular, so the letter needs a new recipient."),
            $typedName !== '' => __("We couldn't find ':name' — pick them from the suggestions.", ['name' => $typedName]),
            default => __($notPennyPostMember),
        };

        if (! $wantsToSend) {
            $validated = $request->validate([
                'body' => LetterRules::body(),
                ...LetterRules::enclosures(),
            ], LetterRules::messages());

            $recipientId = $recipient->idForDraft();
            ($this->saveDraft)($message, $userId, $recipientId, $recipient->circularId, $validated['body'] ?? '', $validated['enclosures'] ?? []);

            $redirect = redirect()
                ->route('messages.edit', $message)
                ->with('status', 'draft-saved')
                ->with('clearLocalDraft', $this->localDraftKeys($message, $wasNew));

            $askedFor = $request->filled('recipient_id') || $typedName !== '' || $recipient->circularRefused;
            if ($recipientId === null && $recipient->circularId === null && $askedFor) {
                $redirect->withInput(['recipient_name' => $recipient->circularRefused ? '' : $typedName])
                    ->with('recipientWarning', $selfBlocked ? $selfWarning : $missingRecipient);
            }

            return $redirect;
        }

        $validator = Validator::make($request->all(), [
            // The circular, if there is one, was checked against the sender's own above.
            'recipient_id' => $recipient->circularId !== null ? ['nullable'] : [
                'required',
                'integer',
                Rule::exists('users', 'id')->whereNull('deleted_at'),
            ],
            'body' => LetterRules::body(required: true),
            ...LetterRules::enclosures(),
        ], [
            'recipient_id.required' => $missingRecipient,
            'recipient_id.exists' => $notPennyPostMember,
            ...LetterRules::messages(),
        ]);

        if ($selfBlocked) {
            $validator->after(fn ($validator) => $validator->errors()->add('recipient_id', $selfWarning));
        }

        if ($validator->fails()) {
            // Not sent — but the text must survive even if they close the tab now.
            $recipientId = $recipient->idForDraft();
            $body = $request->input('body');
            ($this->saveDraft)(
                $message,
                $userId,
                $recipientId,
                $recipient->circularId,
                is_string($body) ? $body : '',
                LetterRules::recoverEnclosures($request->input('enclosures', [])),
            );

            return redirect()
                ->route('messages.edit', $message)
                ->withErrors($validator)
                ->withInput([...$request->except('_token', 'intent'), 'recipient_id' => $recipientId])
                ->with('status', 'send-failed')
                ->with('clearLocalDraft', $this->localDraftKeys($message, $wasNew));
        }

        $validated = $validator->validated();

        ($this->sealLetter)($request->user(), $message, $validated, $recipient->circularId);

        if ($recipient->circularId === null && (int) $validated['recipient_id'] === $userId) {
            return to_route('journal.index')
                ->with('clearLocalDraft', $this->localDraftKeys($message, $wasNew));
        }

        return redirect()
            ->to($recipient->circularId !== null
                ? route('circulars.show', $recipient->circularId)
                : route('correspondence.show', $message->recipient))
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
            'body' => LetterRules::body(),
            'recipient_name' => ['nullable', 'string', 'max:255'],
            'enclosures' => ['nullable', 'array'],
        ], LetterRules::messages());

        $body = $validated['body'] ?? '';

        // An untouched compose page shouldn't leave empty drafts behind.
        if (! $message->exists && trim($body) === '') {
            return response()->json(['saved' => false]);
        }

        $userId = $request->user()->id;
        $recipient = LetterRecipient::resolve(
            $request->user(),
            $request->input('recipient_id'),
            $request->input('circular_id'),
            trim($validated['recipient_name'] ?? ''),
        );

        ($this->saveDraft)(
            $message,
            $userId,
            $recipient->idForDraft(),
            $recipient->circularId,
            $body,
            LetterRules::recoverEnclosures($validated['enclosures'] ?? []),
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

    /**
     * The localStorage suffixes the compose page used for this letter,
     * which the next page load clears once the server has the text.
     */
    protected function localDraftKeys(Message $message, bool $wasNew): array
    {
        return $wasNew ? ['new', (string) $message->id] : [(string) $message->id];
    }
}
