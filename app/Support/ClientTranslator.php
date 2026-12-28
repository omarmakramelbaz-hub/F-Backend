<?php

namespace App\Support;

use Illuminate\Translation\Translator;

/** On another restaurant's copy, the dashboard's texts carry that restaurant's name (AppServiceProvider). */
class ClientTranslator extends Translator
{
    public function get($key, array $replace = [], $locale = null, $fallback = true)
    {
        $line = parent::get($key, $replace, $locale, $fallback);
        // A text that has no translation is its own key, and stays as it was asked for.
        return $line === $key ? $line : self::named($line);
    }

    private static function named($line)
    {
        if (is_array($line)) return array_map([self::class, 'named'], $line);
        return is_string($line) ? Client::text($line) : $line;
    }
}
