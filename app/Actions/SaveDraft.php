<?php

namespace App\Actions;

use App\Models\Message;
use Illuminate\Support\Facades\Validator;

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

    /** Preserve complete links during autosave or recovery from a failed send. */
    public function validEnclosures(mixed $urls): array
    {
        return collect(is_array($urls) ? $urls : [])
            ->map(fn ($url) => is_string($url) ? trim($url) : null)
            ->filter(fn ($url) => $url && Validator::make(['url' => $url], ['url' => ['url', 'max:2048']])->passes())
            ->take(5)
            ->values()
            ->all();
    }
}
