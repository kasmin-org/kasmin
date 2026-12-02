<?php

namespace App\Support\View;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * A translation with some of its values in bold (P16, 0.46.2). The text of the translation is escaped like every other
 * output – translations come from Weblate, and a translation must never bring its own markup into a page or mail. Only the
 * markup of this class is added, around the escaped values named in $strong.
 */
class StrongTrans
{
    /**
     * @param  array<string, string|int|float>  $replace  values put in as plain text
     * @param  array<string, string|int|float>  $strong  values put in as plain text in <strong>
     */
    public static function make(string $key, array $replace = [], array $strong = [], ?string $locale = null): HtmlString
    {
        $tokens = [];
        foreach ($strong as $name => $value) {
            $token = 'kasmin'.Str::random(16).'token';
            $tokens[$token] = '<strong>'.e((string) $value).'</strong>';
            $replace[$name] = $token;
        }
        $text = e((string) __($key, $replace, $locale));

        return new HtmlString(strtr($text, $tokens));
    }
}
