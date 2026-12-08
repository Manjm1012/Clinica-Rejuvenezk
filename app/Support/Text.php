<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Textos públicos recortados sin partir palabras (subtítulo del hero, tarjetas, meta description).
 */
class Text
{
    /**
     * Recorta a $limit caracteres por palabra completa y termina en "…".
     * Quita la puntuación suelta antes del "…" ("piel,…" → "piel…"). Si cabe, lo deja igual.
     */
    public static function excerpt(?string $text, int $limit): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $text)));

        if (mb_strwidth($text, 'UTF-8') <= $limit) {
            return $text;
        }

        $cut = Str::limit($text, $limit, '', preserveWords: true);

        return rtrim($cut, " \t,;:.-–—").'…';
    }
}
