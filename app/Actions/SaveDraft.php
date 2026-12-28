<?php

namespace App\Actions;

use App\Models\Message;

class SaveDraft
{
    public function __invoke(Message $message, int $userId, ?int $recipientId, string $body, array $enclosures): void
    {
        $message->sender_id = $userId;
        $message->fill([
            'recipient_id' => $recipientId,
            'body' => $body,
            'enclosures' => ! empty($enclosures) ? $enclosures : null,
            'is_draft' => true,
            'scheduled_for' => null,
            'sent_at' => null,
        ])->save();
    }
}
