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
        $circular->addMember($request->filled('member_id')
            ? User::query()->whereNotNull('name')->find($request->integer('member_id')) ?? $this->memberNotFound()
            : $this->findMember($request->input('member')));

        return to_route('circulars.show', $circular);
    }

    public function leave(Request $request, Circular $circular): RedirectResponse
    {
        Gate::authorize('view', $circular);

        $circular->members()->detach($request->user());

        return to_route('correspondence.index');
    }

    /**
     * By @username, or by full name or username when that fits only one person.
     * A new member can read every past letter, so never guess between two.
     */
    private function findMember(string $typed): User
    {
        $typed = mb_strtolower(trim($typed));
        $members = User::query()->whereNotNull('name');

        if (str_starts_with($typed, '@')) {
            return $members->where('username', substr($typed, 1))->first() ?? $this->memberNotFound();
        }

        $matches = $members->where(fn ($query) => $query
            ->whereRaw('LOWER(TRIM(name)) = ?', [$typed])->orWhere('username', $typed))->limit(2)->get();
        if ($matches->count() > 1) {
            throw ValidationException::withMessages([
                'member' => __('That could be more than one person. Pick the right one from the suggestions.'),
            ]);
        }

        return $matches->first() ?? $this->memberNotFound();
    }

    private function memberNotFound(): never
    {
        throw ValidationException::withMessages([
            'member' => __("We couldn't find that person. Pick them from the suggestions, or type their full name or @username."),
        ]);
    }
}
