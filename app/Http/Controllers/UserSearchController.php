<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));

        $users = User::query()
            ->whereNotNull('name')
            ->when(! $request->user()->can('journal'), fn ($q) => $q->whereKeyNot($request->user()->id))
            ->when($query !== '', fn ($builder) => $builder->where('name', 'like', "%{$query}%"))
            ->orderByRaw('CASE WHEN LOWER(TRIM(name)) = ? THEN 0 ELSE 1 END', [mb_strtolower($query)])
            ->orderBy('name')
            ->orderBy('id')
            ->limit(10)
            ->get(['id', 'name', 'username']);

        $circulars = $request->user()->circulars()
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
