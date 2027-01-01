<?php

namespace App\Actions;

use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SealLetter
{
    public function __invoke(User $sender, Message $message, array $validated, ?int $circularId = null): void
    {
        DB::transaction(function () use ($sender, $message, $validated, $circularId) {
            $message->claimDraft();

            if ($circularId === null && $sender->can('journal') && (int) $validated['recipient_id'] === $sender->id) {
                $message->body = $validated['body'];
                $message->enclosures = $validated['enclosures'] ?? null;
                $message->appendToJournal($sender, today()->toDateString());

                return;
            }

            $sealedAt = now();
            $message->sender_id = $sender->id;
            $message->fill([
                'recipient_id' => $circularId === null ? $validated['recipient_id'] : null,
                'circular_id' => $circularId,
                'body' => $validated['body'],
                'enclosures' => ! empty($validated['enclosures']) ? $validated['enclosures'] : null,
                'is_draft' => false,
                'scheduled_for' => Message::nextBatchFor($sealedAt),
                'sent_at' => $sealedAt,
            ])->save();
        });
    }
}
