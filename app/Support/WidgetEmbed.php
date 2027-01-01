<?php

namespace App\Support;

use Dom\HTMLDocument;

/**
 * Reads a pasted widget (Discord's iframe snippet, or just its address). Only the address and the size are taken: the
 * page writes its own sandboxed iframe, so nothing else of a snippet ever reaches visitors.
 */
class WidgetEmbed
{
    /** @return array{src: string, width: int, height: int}|null null when there is no https address of another site in it */
    public static function parse(?string $pasted): ?array
    {
        $src = trim((string) $pasted);
        $frame = null;
        if (str_contains($src, '<')) {
            $frame = HTMLDocument::createFromString($src, LIBXML_NOERROR)->querySelector('iframe');
            $src = trim((string) $frame?->getAttribute('src'));
        }

        $host = strtolower((string) parse_url($src, PHP_URL_HOST));
        if (filter_var($src, FILTER_VALIDATE_URL) === false || strtolower((string) parse_url($src, PHP_URL_SCHEME)) !== 'https'
            // The sandbox does not hold a page of this very site.
            || in_array($host, [strtolower(request()->getHost()), strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST))], true)) {
            return null;
        }

        return [
            'src' => $src,
            'width' => self::size($frame?->getAttribute('width'), 350, 1200),
            'height' => self::size($frame?->getAttribute('height'), 500, 1000),
        ];
    }

    private static function size(?string $value, int $default, int $max): int
    {
        return ctype_digit((string) $value) ? max(100, min($max, (int) $value)) : $default;
    }
}
