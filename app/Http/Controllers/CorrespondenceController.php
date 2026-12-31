<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CorrespondenceController extends Controller
{
    /** Include addressed drafts only for their author, without counting them as sent. */
    public function index(Request $request): View
    {
        $userId = $request->user()->id;

        $threads = Message::query()
            ->whereNull('journal_date')
            ->whereNull('circular_id')
            ->where(function ($query) use ($request, $userId) {
                $query->where(fn ($letters) => $letters->visibleTo($userId))
                    ->orWhere(fn ($drafts) => $drafts->drafts()->where('sender_id', $userId)
                        ->whereNotNull('recipient_id')
                        ->when($request->user()->can('journal'), fn ($q) => $q->where('recipient_id', '!=', $userId)));
            })
            ->selectRaw('CASE WHEN sender_id = ? THEN recipient_id ELSE sender_id END AS person_id', [$userId])
            ->selectRaw('SUM(CASE WHEN is_draft THEN 0 ELSE 1 END) AS letterCount')
            ->selectRaw('SUM(CASE WHEN is_draft THEN 1 ELSE 0 END) AS draftCount')
            ->selectRaw('MAX(CASE WHEN recipient_id = ? AND delivered_at IS NOT NULL AND read_at IS NULL THEN 1 ELSE 0 END) AS hasUnread', [$userId])
            ->selectRaw('MAX(COALESCE(sent_at, updated_at)) AS latest')
            ->groupBy('person_id');

        // Load one row per correspondent, including anonymized former members.
        $correspondences = User::withTrashed()
            ->joinSub($threads, 'threads', 'threads.person_id', '=', 'users.id')
            ->orderByDesc('threads.latest')
            ->orderBy('users.id')
            ->get(['users.id', 'users.name', 'threads.letterCount', 'threads.draftCount', 'threads.hasUnread']);

        $drafts = $request->user()
            ->sentMessages()
            ->drafts()
            ->count();

        $circulars = $request->user()->circulars()
            ->withCount([
                'letters as letterCount' => fn ($letters) => $letters->visibleTo($userId),
                'letters as draftCount' => fn ($letters) => $letters->drafts()->where('sender_id', $userId),
            ])
            ->withExists(['letters as hasUnread' => fn ($letters) => $letters->delivered()
                ->where('sender_id', '!=', $userId)
                ->whereColumn('messages.delivered_at', '>', 'circular_user.last_read_at')])
            ->orderBy('name')
            ->get();

        return view('correspondence.index', [
            'circulars' => $circulars,
            'correspondences' => $correspondences,
            'draftCount' => $drafts,
        ]);
    }

    /** Keep private drafts separate from post, date navigation and read receipts. */
    public function show(Request $request, User $person): View|RedirectResponse
    {
        if ($request->user()->can('journal') && $person->is($request->user())) {
            return to_route('journal.index');
        }

        $userId = $request->user()->id;

        $letters = Message::query()
            ->visibleTo($userId)
            ->whereNull('journal_date')
            ->between($userId, $person)
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->simplePaginate(config('pennypost.letters_per_page'));

        // Only the current page is read. The letters already loaded
        // keep their old read_at, so this page can still show which ones were new.
        $unreadIds = $letters->getCollection()->filter(fn (Message $m) => $m->isUnreadBy($userId))->modelKeys();
        if ($unreadIds !== []) {
            Message::whereKey($unreadIds)->update(['read_at' => now()]);
        }

        return view('correspondence.show', [
            'person' => $person,
            'letters' => $letters,
            'drafts' => $letters->onFirstPage()
                ? $request->user()->sentMessages()->drafts()->where('recipient_id', $person->id)->latest('updated_at')->get()
                : collect(),
        ]);
    }
}
