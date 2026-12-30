<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Asterisks now mark italics, so the ones already in letters are escaped to
 * keep those letters looking the way they were written.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rewrite(fn (string $body) => addcslashes($body, '\\*'));
    }

    public function down(): void
    {
        // Italics written since then stay behind as visible asterisks.
        $this->rewrite(fn (string $body) => preg_replace('/\\\\([\\\\*])/', '$1', $body));
    }

    private function rewrite(callable $change): void
    {
        DB::transaction(function () use ($change) {
            DB::table('messages')->select('id', 'body')->orderBy('id')->each(function ($letter) use ($change) {
                $body = $change((string) $letter->body);
                if ($body !== (string) $letter->body) {
                    DB::table('messages')->where('id', $letter->id)->update(['body' => $body]);
                }
            });
        });
    }
};
