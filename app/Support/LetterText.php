<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Letters are plain text with one piece of markup: *italics*, within a line.
 * An asterisk or backslash the writer typed is stored as \* or \\. The compose
 * page's editor (resources/js/editor.js) reads and writes the same format.
 */
class LetterText
{
    // An escaped character, or a pair of asterisks with text between them.
    // Anything else, such as an asterisk with no partner, is left as it is.
    private const MARKUP = '/\\\\([\\\\*])|\*((?:[^*\\\\\n]++|\\\\[\\\\*]|\\\\(?![\\\\*]))++)\*/';

    public static function escape(string $text): string
    {
        return addcslashes($text, '\\*');
    }

    /** Safe to print unescaped: everything but the <em> tags is escaped here. */
    public static function html(?string $body): HtmlString
    {
        return new HtmlString(preg_replace_callback(
            self::MARKUP,
            fn ($match) => isset($match[2]) ? '<em>'.self::unescape($match[2]).'</em>' : $match[1],
            e((string) $body),
        ) ?? e(self::plain($body))); // too long for the pattern: better plain than blank
    }

    /** For reading outside the app: italics keep their asterisks, escapes are undone. */
    public static function plain(?string $body): string
    {
        return self::unescape((string) $body);
    }

    private static function unescape(string $text): string
    {
        return preg_replace('/\\\\([\\\\*])/', '$1', $text);
    }
}
