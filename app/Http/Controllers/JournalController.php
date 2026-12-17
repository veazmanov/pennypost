<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class JournalController extends Controller
{
    public function preference(Request $request)
    {
        $request->validate(['enabled' => 'required|boolean']);
        $user = $request->user();
        DB::transaction(function () use ($user, $request) {
            $user->journal_enabled = $request->boolean('enabled');
            $user->save();
            if ($user->journal_enabled) {
                $user->sentMessages()->sent()->where('recipient_id', $user->id)->whereNull('journal_date')
                    ->oldest('sent_at')->oldest('id')->get()
                    ->each(fn ($letter) => $letter->appendToJournal($user, ($letter->sent_at ?? $letter->created_at ?? today())->toDateString()));
            }
        });

        return to_route('profile.edit')->with('status', 'journal-updated');
    }

    public function days(Request $request)
    {
        $user = $request->user();
        $dates = $user->journalEntries()->select('journal_date as day')->getQuery()
            ->union(DB::table('journal_days')->where('user_id', $user->id)->select('day'));
        $days = DB::query()->fromSub($dates, 'dates')
            ->leftJoin('journal_days as titles', function ($join) use ($user) {
                $join->on('titles.day', '=', 'dates.day')->where('titles.user_id', $user->id);
            })
            ->orderByDesc('dates.day')->simplePaginate(31, ['dates.day', 'titles.title']);

        return response()->view('journal-days', compact('days'))->header('Cache-Control', 'private, no-store');
    }

    public function title(Request $request)
    {
        $data = $request->validate([
            'day' => 'required|date_format:Y-m-d|before_or_equal:today',
            'title' => 'present|nullable|string|max:120',
        ]);
        $key = ['user_id' => $request->user()->id, 'day' => $data['day']];
        if ($data['title'] === null) {
            DB::table('journal_days')->where($key)->delete();
        } else {
            DB::table('journal_days')->upsert([$key + ['title' => $data['title']]], ['user_id', 'day'], ['title']);
        }

        return to_route('journal.index', ['day' => $data['day']]);
    }

    public function index(Request $request)
    {
        $request->validate(['day' => 'sometimes|date_format:Y-m-d|before_or_equal:today']);
        $day = CarbonImmutable::parse($request->query('day', 'today'));
        $entry = $request->user()->journalEntries()->where('journal_date', $day->toDateString())->first();
        $days = $request->user()->journalEntries()
            ->whereBetween('journal_date', [$day->startOfMonth()->toDateString(), $day->endOfMonth()->toDateString()])
            ->distinct()->pluck('journal_date');

        $title = DB::table('journal_days')->where('user_id', $request->user()->id)
            ->where('day', $day->toDateString())->value('title');
        $days = $days->merge(DB::table('journal_days')->where('user_id', $request->user()->id)
            ->whereBetween('day', [$day->startOfMonth()->toDateString(), $day->endOfMonth()->toDateString()])
            ->pluck('day'));

        return response()->view('journal', compact('entry', 'day', 'days', 'title'))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, ?int $entry = null)
    {
        $data = $request->validate([
            'day' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'body' => ['required', 'string'],
            'version' => ['sometimes', 'nullable', 'string'],
        ]);

        $item = DB::transaction(function () use ($request, $data, $entry) {
            $user = $request->user();
            $item = $entry ? $user->journalEntries()->lockForUpdate()->findOrFail($entry) : new Message;
            abort_if($item->exists && $request->has('version') && $item->journalVersion() !== $data['version'], 409);
            $occupied = $user->journalEntries()->where('journal_date', $data['day'])
                ->when($entry, fn ($query) => $query->where('id', '!=', $entry))->exists();
            abort_if($occupied, 409, 'This date already has a note.');

            $item->body = $data['body'];
            $item->saveJournalEntry($user, $data['day']);

            return $item;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'url' => route('journal.update', $item),
                'version' => $item->journalVersion(),
            ]);
        }

        return to_route('journal.index', ['day' => $data['day']]);
    }

    public function destroy(Request $request, int $entry)
    {
        $item = $request->user()->journalEntries()->findOrFail($entry);
        abort_if($request->has('version') && $request->input('version') !== $item->journalVersion(), 409);
        $item->delete();

        return back();
    }
}
