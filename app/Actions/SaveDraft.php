<?php

namespace App\Actions;

use App\Models\Message;
use Illuminate\Support\Facades\DB;

class SaveDraft
{
    public function __invoke(Message $message, int $userId, ?int $recipientId, ?int $circularId, string $body, array $enclosures): void
    {
        DB::transaction(function () use ($message, $userId, $recipientId, $circularId, $body, $enclosures) {
            $message->claimDraft();
            $message->sender_id = $userId;
            $message->fill([
                'recipient_id' => $recipientId,
                'circular_id' => $circularId,
                'body' => $body,
                'enclosures' => ! empty($enclosures) ? $enclosures : null,
                'is_draft' => true,
                'scheduled_for' => null,
                'sent_at' => null,
            ])->save();
        });
    }
}
