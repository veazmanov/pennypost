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
                DB::table('messages')->where('sender_id', $user->id)->whereNull('journal_date')->whereColumn('sender_id', 'recipient_id')->where('is_draft', false)
                    ->update([
                        'journal_date' => DB::raw('DATE(COALESCE(sent_at, created_at, CURRENT_TIMESTAMP))'),
                        'delivered_at' => DB::raw('COALESCE(delivered_at, sent_at, CURRENT_TIMESTAMP)'),
                        'read_at' => DB::raw('COALESCE(read_at, sent_at, CURRENT_TIMESTAMP)'),
                    ]);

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
        $entries = $request->user()->journalEntries()->where('journal_date', $day->toDateString())
            ->with('marks.friend:id,name')->oldest('id')->get();
        $days = $request->user()->journalEntries()
            ->whereBetween('journal_date', [$day->startOfMonth()->toDateString(), $day->endOfMonth()->toDateString()])
            ->distinct()->pluck('journal_date');

        $title = DB::table('journal_days')->where('user_id', $request->user()->id)
            ->where('day', $day->toDateString())->value('title');
        $days = $days->merge(DB::table('journal_days')->where('user_id', $request->user()->id)
            ->whereBetween('day', [$day->startOfMonth()->toDateString(), $day->endOfMonth()->toDateString()])
            ->pluck('day'));

        return response()->view('journal', compact('entries', 'day', 'days', 'title'))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, ?int $entry = null)
    {
        $item = $entry ? $request->user()->journalEntries()->findOrFail($entry) : new Message;
        $data = $request->validate([
            'day' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'body' => ['required', 'string', 'max:20000'],
        ]);
        DB::transaction(function () use ($item, $request, $data) {
            $item->body = $data['body'];
            $item->saveJournalEntry($request->user(), $data['day']);
            foreach ($item->marks as $mark) {
                if (! str_contains(str_replace("\r\n", "\n", $item->body), $mark->body)) {
                    $mark->delete();
                }
            }
        });

        return to_route('journal.index', ['day' => $data['day']]);
    }

    public function destroy(Request $request, int $entry)
    {
        $request->user()->journalEntries()->findOrFail($entry)->delete();

        return back();
    }

    public function mark(Request $request, int $entry)
    {
        $item = $request->user()->journalEntries()->findOrFail($entry);
        $data = $request->validate([
            'friend_id' => ['required', 'integer'],
            'passage' => ['required', 'string', 'max:20000'],
        ]);
        $friend = User::whereNotNull('name')->findOrFail($data['friend_id']);
        abort_if($friend->is($request->user()), 422);
        $data['passage'] = str_replace("\r\n", "\n", $data['passage']);
        if (! str_contains(str_replace("\r\n", "\n", $item->body), $data['passage'])) {
            return back()->withErrors(['passage' => 'Choose an exact passage from this note.']);
        }
        $item->marks()->firstOrCreate(['friend_id' => $friend->id, 'body' => $data['passage']]);

        return back();
    }

    public function unmark(Request $request, int $entry, int $mark)
    {
        $request->user()->journalEntries()->findOrFail($entry)->marks()->findOrFail($mark)->delete();

        return back();
    }

    public function pages(Request $request)
    {
        $request->validate(['friend' => ['nullable', 'integer']]);
        $entries = $request->user()->journalEntries();
        if ($request->filled('friend')) {
            $entries->join('journal_marks', 'journal_marks.message_id', '=', 'messages.id')
                ->where('journal_marks.friend_id', $request->integer('friend'))
                ->select('journal_marks.id', 'journal_marks.body', 'journal_date')
                ->orderByDesc('journal_marks.id');
        } else {
            $entries->select('id', 'body', 'journal_date')->orderByDesc('journal_date')->latest('id');
        }

        return response()->json($entries->simplePaginate(5))->header('Cache-Control', 'private, no-store');
    }
}
