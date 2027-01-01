<?php

namespace App\Http\Middleware;

use App\Support\LetterText;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pages opened before letters had italics send exactly what was typed, and can
 * stay open across a deploy. Pages that know the format say so with "italics";
 * from any other, an asterisk is just an asterisk.
 */
class EscapeLettersFromOldPages
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->boolean('italics') && is_string($request->input('body'))) {
            $request->merge(['body' => LetterText::escape($request->input('body'))]);
        }

        return $next($request);
    }
}
