<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** A named group. Every letter to it goes to all its members. */
class Circular extends Model
{
    protected $fillable = ['name'];

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('last_read_at')->withTimestamps();
    }

    public function letters(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** Does nothing for someone already in, so what they haven't read stays unread. */
    public function addMember(User $user): void
    {
        DB::table('circular_user')->insertOrIgnore([
            'circular_id' => $this->id,
            'user_id' => $user->id,
            'last_read_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
