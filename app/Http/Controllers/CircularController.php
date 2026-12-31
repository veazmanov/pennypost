<?php

namespace App\Http\Controllers;

use App\Models\Circular;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CircularController extends Controller
{
    public function create(): View
    {
        return view('circulars.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(['name' => ['required', 'string', 'max:120']]);

        $circular = DB::transaction(function () use ($request, $validated) {
            $circular = Circular::create($validated);
            $circular->addMember($request->user());

            return $circular;
        });

        return to_route('circulars.show', $circular);
    }

    public function show(Request $request, Circular $circular): View
    {
        Gate::authorize('view', $circular);

        $user = $request->user();
        $openedAt = now();
        $lastReadAt = $circular->members()->findOrFail($user->id)->pivot->last_read_at;

        $letters = $circular->letters()
            ->visibleTo($user)
            ->with('sender')
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->simplePaginate(config('pennypost.letters_per_page'));

        // The newest letters are on the first page, so only opening that one counts as reading.
        if ($letters->onFirstPage()) {
            $circular->members()->updateExistingPivot($user->id, ['last_read_at' => $openedAt]);
        }

        return view('circulars.show', [
            'circular' => $circular,
            'members' => $circular->members()->orderBy('name')->get(),
            'letters' => $letters,
            'lastReadAt' => $lastReadAt,
            'drafts' => $letters->onFirstPage()
                ? $user->sentMessages()->drafts()->where('circular_id', $circular->id)->latest('updated_at')->get()
                : collect(),
        ]);
    }

    public function addMember(Request $request, Circular $circular): RedirectResponse
    {
        Gate::authorize('view', $circular);

        $request->validate([
            'member' => ['required', 'string', 'max:255'],
            'member_id' => ['nullable', 'integer'], // set when they picked a suggestion
        ]);
        $picked = $request->filled('member_id')
            ? User::query()->whereNotNull('name')->find($request->integer('member_id'))
            : null;
        $circular->addMember($picked ?? $this->findMember($request->input('member')));

        return to_route('circulars.show', $circular);
    }

    public function leave(Request $request, Circular $circular): RedirectResponse
    {
        Gate::authorize('view', $circular);

        $circular->members()->detach($request->user());

        return to_route('correspondence.index');
    }

    /** By @username, or by full name when only one member has it. */
    private function findMember(string $typed): User
    {
        $typed = mb_strtolower(trim($typed));
        $members = User::query()->whereNotNull('name');

        $byUsername = (clone $members)->whereRaw('LOWER(username) = ?', [ltrim($typed, '@')])->first();
        if ($byUsername) {
            return $byUsername;
        }

        $byName = $members->whereRaw('LOWER(TRIM(name)) = ?', [$typed])->limit(2)->get();
        if ($byName->count() === 1) {
            return $byName->first();
        }

        throw ValidationException::withMessages(['member' => $byName->isEmpty()
            ? __("We couldn't find that person. Pick them from the suggestions, or type their full name or @username.")
            : __('More than one person has that name. Pick the right one from the suggestions.')]);
    }
}
