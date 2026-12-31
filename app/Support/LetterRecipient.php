<?php

namespace App\Support;

use App\Models\Circular;
use App\Models\User;

/** Who a letter is addressed to: one person or one circular, never both. */
class LetterRecipient
{
    /** Set only when the sender is in the circular at this moment. */
    public readonly ?int $circularId;

    /** They asked for a circular they aren't (or are no longer) in. */
    public readonly bool $circularRefused;

    private function __construct(
        private User $sender,
        public readonly mixed $id,
        mixed $circularId = null,
    ) {
        $this->circularId = is_numeric($circularId) && $sender->circulars()->whereKey((int) $circularId)->exists()
            ? (int) $circularId
            : null;
        $this->circularRefused = filled($circularId) && $this->circularId === null;
    }

    /** A circular never falls back to a person, or a letter could reach the wrong one. */
    public static function resolve(User $sender, mixed $id, mixed $circularId, string $name): self
    {
        if (filled($circularId)) {
            return new self($sender, null, $circularId);
        }

        if (blank($id) && $name !== '') {
            $match = self::resolveByName($sender, $name);

            return $match instanceof Circular
                ? new self($sender, null, $match->id)
                : new self($sender, $match?->id);
        }

        return new self($sender, $id);
    }

    public function blockedSelf(): bool
    {
        return ! $this->sender->can('journal') && (int) $this->id === $this->sender->id;
    }

    /**
     * An active, onboarded member (yourself included) or one of the sender's
     * circulars whose name matches exactly (ignoring case and surrounding
     * spaces). Names aren't unique, so if more than one matches we don't guess.
     */
    private static function resolveByName(User $sender, string $name): User|Circular|null
    {
        $name = mb_strtolower(trim($name));
        $people = User::query()
            ->whereNotNull('name')
            ->whereRaw('LOWER(TRIM(name)) = ?', [$name])
            ->limit(2)
            ->get(['id']);
        $circulars = $sender->circulars()->whereRaw('LOWER(TRIM(name)) = ?', [$name])->limit(2)->get();
        $matches = [...$people, ...$circulars];

        return count($matches) === 1 ? $matches[0] : null;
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
