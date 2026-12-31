<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Username
{
    public const MIN = 3;

    public const MAX = 30;

    /** A free username made from someone's name: isla-fairweather, then isla-fairweather-2. */
    public static function from(string $name): string
    {
        // Names that can't be written in plain letters fall back to "member".
        $base = Str::slug($name) ?: 'member';

        for ($n = 1; ; $n++) {
            $suffix = $n === 1 ? '' : '-'.$n;
            $username = rtrim(substr($base, 0, self::MAX - strlen($suffix)), '-').$suffix;

            if (strlen($username) >= self::MIN && DB::table('users')->where('username', $username)->doesntExist()) {
                return $username;
            }
        }
    }
}
