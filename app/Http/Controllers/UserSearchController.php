<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        // Typed as "@ada" or "ada", either way.
        $query = ltrim(trim((string) $request->query('q', '')), '@');
        // Set when adding someone to a circular: offer only people who aren't in it yet.
        $joining = $request->filled('not_in')
            ? $request->user()->circulars()->findOrFail($request->integer('not_in'))
            : null;

        $users = User::query()
            ->whereNotNull('name')
            ->when(! $request->user()->can('journal'), fn ($q) => $q->whereKeyNot($request->user()->id))
            ->when($joining, fn ($q) => $q->whereNotIn('id', $joining->members()->select('users.id')))
            ->when($query !== '', fn ($builder) => $builder->where(fn ($q) => $q
                ->where('name', 'like', "%{$query}%")->orWhere('username', 'like', "%{$query}%")))
            ->orderByRaw('CASE WHEN ? IN (LOWER(TRIM(name)), LOWER(username)) THEN 0 ELSE 1 END', [mb_strtolower($query)])
            ->orderBy('name')
            ->orderBy('id')
            ->limit(10)
            ->get(['id', 'name', 'username']);

        $circulars = $joining ? [] : $request->user()->circulars()
            ->when($query !== '', fn ($builder) => $builder->where('name', 'like', "%{$query}%"))
            ->orderByRaw('CASE WHEN LOWER(TRIM(name)) = ? THEN 0 ELSE 1 END', [mb_strtolower($query)])
            ->orderBy('name')
            ->orderBy('circulars.id')
            ->limit(5)
            ->get(['circulars.id', 'name'])
            ->map(fn ($circular) => ['id' => $circular->id, 'name' => $circular->name, 'circular' => true]);

        return response()->json([...$circulars, ...$users]);
    }
}
