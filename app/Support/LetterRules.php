<?php

namespace App\Support;

use Illuminate\Support\Facades\Validator;

class LetterRules
{
    public static function body(bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'max:'.config('pennypost.max_letter_length')];
    }

    private static function link(): array
    {
        return ['url', 'max:'.config('pennypost.max_enclosure_length')];
    }

    public static function enclosures(): array
    {
        return [
            'enclosures' => ['nullable', 'array', 'max:'.config('pennypost.max_enclosures')],
            'enclosures.*' => self::link(),
        ];
    }

    public static function messages(): array
    {
        return [
            'body.max' => __('You have run out of ink.'),
            'enclosures.*.max' => __('Links must be :max characters or fewer.'),
            'enclosures.*.url' => __("One of those links doesn't look right."),
        ];
    }

    // Autosave and failed sends keep the body even when a link is incomplete.
    public static function recoverEnclosures(mixed $urls): array
    {
        return collect(is_array($urls) ? $urls : [])
            ->map(fn ($url) => is_string($url) ? trim($url) : null)
            ->filter(fn ($url) => $url && Validator::make(['url' => $url], ['url' => self::link()])->passes())
            ->take(config('pennypost.max_enclosures'))
            ->values()
            ->all();
    }
}
