<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use LogicException;

class Message extends Model
{
    use HasFactory;


    protected $fillable = [
        'sender_id',
        'recipient_id',
        'circular_id',
        'body',
        'enclosures',
        'is_draft',
        'scheduled_for',
        'sent_at',
    ];

    protected static function booted(): void
    {
        static::saving(function (Message $message) {
            if ($message->recipient_id !== null && $message->circular_id !== null) {
                throw new LogicException('A letter goes to a person or a circular, never both.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_draft' => 'boolean',
            'scheduled_for' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'read_at' => 'immutable_datetime',
            'enclosures' => 'array',
        ];
    }

    /**
     * Call first in a transaction that saves over a draft. Writing the row takes
     * the database's write lock, so the draft can't be sealed (say, from another
     * tab) between this check and the save.
     */
    public function claimDraft(): void
    {
        if (! $this->exists) {
            return;
        }

        abort_unless(static::whereKey($this->getKey())->drafts()->update(['is_draft' => true]) === 1, 404);
        $this->refresh();
    }

    public function marks(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(JournalMark::class);
    }

    public function saveJournalEntry(User $author, string $date): void
    {
        $this->sender_id = $this->recipient_id = $author->id;
        $this->circular_id = null;
        $this->journal_date = $date;
        $this->is_draft = false;
        $this->sent_at ??= now();
        $this->scheduled_for ??= $this->sent_at;
        $this->delivered_at ??= $this->sent_at;
        $this->read_at ??= $this->sent_at;
        $this->save();
    }

    public function journalVersion(): string
    {
        return hash('sha256', $this->id.'|'.$this->journal_date.'|'.$this->body);
    }

    /** Caller holds a transaction. Preserve the existing page when importing self-mail. */
    public function appendToJournal(User $author, string $date): void
    {
        $page = $author->journalEntries()->where('journal_date', $date)->lockForUpdate()->first();
        if (! $page) {
            $this->saveJournalEntry($author, $date);

            return;
        }

        $page->body .= "\n\n".$this->body;
        $page->enclosures = array_merge($page->enclosures ?? [], $this->enclosures ?? []) ?: null;
        $page->save();
        if ($this->exists) {
            $this->delete();
        }
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id')->withTrashed();
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id')->withTrashed();
    }

    public function circular(): BelongsTo
    {
        return $this->belongsTo(Circular::class);
    }

    public function isDelivered(): bool
    {
        return $this->delivered_at !== null;
    }

    /**
     * Delivered to this user and not yet opened. Your own letters are never
     * unread to you, except ones you wrote to yourself.
     */
    public function isUnreadBy(User|int $user): bool
    {
        $userId = $user instanceof User ? $user->id : $user;

        return $this->recipient_id === $userId && $this->isDelivered() && $this->read_at === null;
    }


    public function scopeDelivered(Builder $query): Builder
    {
        return $query->whereNotNull('delivered_at');
    }

    public function scopeUndelivered(Builder $query): Builder
    {
        return $query->whereNull('delivered_at');
    }

    public function scopeDrafts(Builder $query): Builder
    {
        return $query->where('is_draft', true);
    }

    public function scopeSent(Builder $query): Builder
    {
        return $query->where('is_draft', false);
    }

    public function scopeDue(Builder $query, ?CarbonInterface $asOf = null): Builder
    {
        return $query->sent()->undelivered()->where('scheduled_for', '<=', $asOf ?? now());
    }

    /**
     * Sealed letters this user is allowed to see: every delivered letter
     * they sent or received, or that went to a circular they are in, plus
     * their own letters still in the post.
     * Someone else's letter to them stays hidden until post day.
     */
    public function scopeVisibleTo(Builder $query, User|int $user): Builder
    {
        $userId = $user instanceof User ? $user->id : $user;

        return $query->sent()
            ->where(function ($query) use ($userId) {
                $query->where('sender_id', $userId)->orWhere('recipient_id', $userId)
                    ->orWhereIn('circular_id', DB::table('circular_user')->where('user_id', $userId)->select('circular_id'));
            })
            ->where(function ($query) use ($userId) {
                $query->whereNotNull('delivered_at')->orWhere('sender_id', $userId);
            });
    }

    /**
     * Letters in either direction between two people.
     */
    public function scopeBetween(Builder $query, User|int $a, User|int $b): Builder
    {
        $a = $a instanceof User ? $a->id : $a;
        $b = $b instanceof User ? $b->id : $b;

        return $query->where(function ($query) use ($a, $b) {
            $query->where(function ($q) use ($a, $b) {
                $q->where('sender_id', $a)->where('recipient_id', $b);
            })->orWhere(function ($q) use ($a, $b) {
                $q->where('sender_id', $b)->where('recipient_id', $a);
            });
        });
    }

    /** First scheduled delivery at least 24 hours after sealing. */
    public static function nextBatchFor(?CarbonInterface $sentAt = null): CarbonImmutable
    {
        $sealed = CarbonImmutable::instance($sentAt ?? now())->utc();

        return self::nextDeliveryAt($sealed->addDay());
    }

    public static function cutoffFor(CarbonInterface $batch): CarbonImmutable
    {
        return CarbonImmutable::instance($batch)->utc()->subDay();
    }

    /**
     * The delivery moment on $date, or null if $date isn't a delivery day.
     */
    protected static function deliveryOn(CarbonImmutable $date): ?CarbonImmutable
    {
        if (! in_array($date->dayOfWeek, config('pennypost.delivery_days'), true)) {
            return null;
        }

        [$hour, $minute] = array_map('intval', explode(':', config('pennypost.delivery_time')));

        return $date->setTime($hour, $minute);
    }

    public static function scheduleDescription(): string
    {
        $when = count(config('pennypost.delivery_days')) === 7
            ? __('every day')
            : __('on :days', ['days' => self::deliveryDayNames()]);

        return __('The post arrives :when at :time UTC. Each letter travels for at least 24 hours.', [
            'when' => $when,
            'time' => config('pennypost.delivery_time'),
        ]);
    }

    /**
     * "Mondays and Thursdays", "Mondays, Wednesdays and Fridays", ...
     */
    public static function deliveryDayNames(): string
    {
        $names = collect(config('pennypost.delivery_days'))->sort()
            ->map(fn (int $day) => CarbonImmutable::now()->next($day)->format('l').'s');

        return $names->count() > 1
            ? $names->slice(0, -1)->implode(', ').' '.__('and').' '.$names->last()
            : $names->first();
    }

    public static function humanDayLabel(CarbonInterface $date): string
    {
        $date = CarbonImmutable::instance($date)->startOfDay();
        $today = CarbonImmutable::now('UTC')->startOfDay();

        return match (true) {
            $date->equalTo($today) => __('today'),
            $date->equalTo($today->addDay()) => __('tomorrow'),
            default => $date->format('D, j M'),
        };
    }

    /**
     * The next delivery event, full stop — regardless of whether a new
     * letter could still catch it. Distinct from nextBatchFor(): on a
     * delivery day before the delivery time, today's delivery (built from
     * letters sealed before the last cutoff) hasn't gone out yet, so
     * "next delivery" is today.
     */
    public static function nextDeliveryAt(?CarbonInterface $asOf = null): CarbonImmutable
    {
        $asOf = CarbonImmutable::instance($asOf ?? now())->setTimezone('UTC');
        $probe = $asOf->startOfDay();

        for ($i = 0; $i < 8; $i++) {
            $slot = self::deliveryOn($probe);

            if ($slot && $asOf->lessThanOrEqualTo($slot)) {
                return $slot;
            }

            $probe = $probe->addDay();
        }

        throw new LogicException('No delivery days are configured.');
    }

    public function hasEnclosures(): bool
    {
        return ! empty($this->enclosures);
    }





}
