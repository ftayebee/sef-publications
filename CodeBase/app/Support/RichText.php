<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Sanitizes author-supplied rich text before it is stored.
 *
 * Everything rendered with v-html on the client has passed through here, so
 * the allow-list is intentionally small: structural and inline formatting
 * only, no attributes, no links, no embedded media.
 */
class RichText
{
    private const ALLOWED_ELEMENTS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup',
        'ul', 'ol', 'li', 'blockquote', 'code', 'h3', 'h4',
    ];

    private static ?HtmlSanitizer $sanitizer = null;

    /**
     * Returns safe HTML, or null when the content has no visible text.
     */
    public static function sanitize(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        $clean = trim(self::sanitizer()->sanitize($html));

        return self::toText($clean) === '' ? null : $clean;
    }

    /**
     * Plain-text rendering used for search and list previews.
     */
    public static function toText(?string $html): string
    {
        if ($html === null) {
            return '';
        }

        // Keep words in adjacent blocks apart: "<p>a</p><p>b</p>" => "a b".
        $spaced = preg_replace('/<(\/p|\/li|\/h[1-6]|\/blockquote|br\s*\/?)>/i', '$0 ', $html) ?? $html;
        $text = html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    private static function sanitizer(): HtmlSanitizer
    {
        if (self::$sanitizer === null) {
            $config = (new HtmlSanitizerConfig)->withMaxInputLength(200_000);

            foreach (self::ALLOWED_ELEMENTS as $element) {
                $config = $config->allowElement($element);
            }

            self::$sanitizer = new HtmlSanitizer($config);
        }

        return self::$sanitizer;
    }
}
