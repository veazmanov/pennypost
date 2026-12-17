<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $duplicates = DB::table('messages')->whereNotNull('journal_date')
                ->select('sender_id', 'journal_date')->groupBy('sender_id', 'journal_date')
                ->havingRaw('COUNT(*) > 1')->get();

            foreach ($duplicates as $day) {
                $notes = DB::table('messages')->where((array) $day)->orderBy('id')->get();
                $keep = $notes->first()->id;
                $links = $notes->flatMap(fn ($note) => json_decode($note->enclosures ?? '[]', true, 512, JSON_THROW_ON_ERROR) ?? []);
                DB::table('messages')->where('id', $keep)->update([
                    'body' => $notes->pluck('body')->implode("\n\n"),
                    'enclosures' => $links->isEmpty() ? null : $links->toJson(JSON_THROW_ON_ERROR),
                    'updated_at' => $notes->max('updated_at'),
                ]);

                $merged = $notes->skip(1)->pluck('id');
                DB::table('journal_marks')->whereIn('message_id', $merged)->update(['message_id' => $keep]);
                DB::table('messages')->whereIn('id', $merged)->delete();
            }

            // Ordinary letters have a null journal_date and remain unrestricted.
            Schema::table('messages', function (Blueprint $table) {
                $table->unique(['sender_id', 'journal_date']);
                $table->dropIndex(['sender_id', 'journal_date']);
            });
        });
    }

    public function down(): void
    {
        // Keep the combined text intact. Edits may have changed paragraph boundaries.
        Schema::table('messages', function (Blueprint $table) {
            $table->index(['sender_id', 'journal_date']);
            $table->dropUnique(['sender_id', 'journal_date']);
        });
    }
};
