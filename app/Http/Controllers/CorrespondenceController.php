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
}
