<?php

namespace App\Actions;

use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SealLetter
{
    public function __invoke(User $sender, Message $message, array $validated): void
    {
        if ($sender->journal_enabled && (int) $validated['recipient_id'] === $sender->id) {
            $message->body = $validated['body'];
            $message->enclosures = $validated['enclosures'] ?? null;
            DB::transaction(fn () => $message->appendToJournal($sender, today()->toDateString()));

            return;
        }

        $sealedAt = now();
        $message->sender_id = $sender->id;
        $message->fill([
            'recipient_id' => $validated['recipient_id'],
            'body' => $validated['body'],
            'enclosures' => ! empty($validated['enclosures']) ? $validated['enclosures'] : null,
            'is_draft' => false,
            'scheduled_for' => Message::nextBatchFor($sealedAt),
            'sent_at' => $sealedAt,
        ])->save();
    }
}
