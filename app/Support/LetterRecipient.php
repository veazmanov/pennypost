<?php

namespace App\Support;

use App\Models\User;

class LetterRecipient
{
    private function __construct(
        private User $sender,
        public readonly mixed $id,
    ) {}

    public static function resolve(User $sender, mixed $id, string $name): self
    {
        if (blank($id) && $name !== '') {
            $id = self::resolveRecipientByName($name)?->id;
        }

        return new self($sender, $id);
    }

    public function blockedSelf(): bool
    {
        return ! $this->sender->journal_enabled && (int) $this->id === $this->sender->id;
    }

    /**
     * An active, onboarded member (yourself included) whose name matches
     * exactly (ignoring case and surrounding spaces). Names aren't unique,
     * so if more than one person matches we don't guess.
     */
    private static function resolveRecipientByName(string $name): ?User
    {
        $matches = User::query()
            ->whereNotNull('name')
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($name))])
            ->limit(2)
            ->get(['id']);

        return $matches->count() === 1 ? $matches->first() : null;
    }

    public function idForDraft(): ?int
    {
        $id = $this->id;
        if ($this->blockedSelf() || ! is_numeric($id)) {
            return null;
        }

        // SoftDeletes keeps deleted members out of this query.
        return User::whereKey((int) $id)->exists() ? (int) $id : null;
    }
}
