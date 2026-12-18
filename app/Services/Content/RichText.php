<?php

declare(strict_types=1);

namespace App\Services\Content;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

final class RichText
{
    public const ALLOWED_ELEMENTS = ['p', 'br', 'strong', 'em', 'u', 's', 'ul', 'ol', 'li', 'h2', 'h3', 'blockquote', 'code', 'pre'];

    public const LINK_SCHEMES = ['http', 'https', 'mailto'];

    private const DROPPED_ELEMENTS = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'noscript', 'template',
        'svg', 'math', 'title', 'head', 'link', 'meta', 'base', 'textarea', 'select', 'option', 'button', 'input',
        'form', 'audio', 'video', 'source', 'canvas', 'img', 'picture', 'map', 'area', 'dialog', 'noembed', 'noframes',
    ];

    private const MAX_INPUT = 200_000;

    private static ?HtmlSanitizer $sanitizer = null;

    public static function sanitize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = self::normalize($value);

        if ($value === '') {
            return null;
        }

        $clean = trim(self::looksLikeHtml($value) ? self::cleanHtml($value) : self::textToHtml($value));

        return self::isBlank($clean) ? null : $clean;
    }

    public static function sanitizeInput(mixed $value): mixed
    {
        return is_string($value) ? self::sanitize($value) : $value;
    }

    public static function render(?string $stored): string
    {
        return self::sanitize($stored) ?? '';
    }

    public static function plainText(?string $stored): string
    {
        $html = self::render($stored);

        if ($html === '') {
            return '';
        }

        $html = (string) preg_replace('#<br\s*/?>#i', "\n", $html);
        $html = (string) preg_replace('#<li[^>]*>#i', '- ', $html);
        $html = (string) preg_replace('#</(p|h2|h3|blockquote|pre)>#i', "\n\n", $html);
        $html = (string) preg_replace('#</(li|ul|ol)>#i', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace("/[ \t\x{00A0}]+\n/u", "\n", $text);
        $text = (string) preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }

    public static function isBlank(string $html): bool
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace('/[\s\x{00A0}\x{200B}-\x{200D}\x{2060}\x{FEFF}]+/u', '', $text) === '';
    }

    private static function cleanHtml(string $html): string
    {

        $html = (string) preg_replace('~<(style|title|textarea|noscript|noembed|noframes|xmp|template)\b[^>]*>.*?</\1\s*>~is', '', $html);

        $clean = self::tidy(self::sanitizer()->sanitize($html));

        return self::looksLikeHtml($clean) || trim($clean) === '' ? $clean : '<p>'.$clean.'</p>';
    }

    /**
     * The serializer encodes "=", "@", quotes... as numeric entities and writes "<br />". Both are valid but make
     * LIKE searches miss e-mails and "a=b". Decode text and attribute values once, then escape only what must be.
     */
    private static function tidy(string $html): string
    {
        $out = '';

        foreach (preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $i => $part) {
            $out .= $i % 2 === 1
                ? self::tidyTag($part)
                : htmlspecialchars(html_entity_decode($part, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        return $out;
    }

    private static function tidyTag(string $tag): string
    {
        if (preg_match('~^<br\s*/?>$~i', $tag) === 1) {
            return '<br>';
        }

        return (string) preg_replace_callback(
            '/(\s[a-z-]+=")([^"]*)(")/i',
            static fn (array $m): string => $m[1].htmlspecialchars(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').$m[3],
            $tag,
        );
    }

    private static function sanitizer(): HtmlSanitizer
    {
        return self::$sanitizer ??= new HtmlSanitizer(self::config());
    }

    private static function config(): HtmlSanitizerConfig
    {
        $config = (new HtmlSanitizerConfig)
            ->defaultAction(HtmlSanitizerAction::Block)
            ->allowLinkSchemes(self::LINK_SCHEMES)
            ->allowRelativeLinks(false)
            ->withMaxInputLength(self::MAX_INPUT);

        foreach (self::ALLOWED_ELEMENTS as $element) {
            $config = $config->allowElement($element);
        }

        $config = $config->allowElement('a', ['href'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
            ->forceAttribute('a', 'target', '_blank');

        foreach (self::DROPPED_ELEMENTS as $element) {
            $config = $config->dropElement($element);
        }

        return $config;
    }

    private static function normalize(string $value): string
    {
        $value = mb_scrub($value, 'UTF-8');
        $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        return trim(mb_substr($value, 0, self::MAX_INPUT));
    }

    private static function looksLikeHtml(string $value): bool
    {
        return preg_match('~</?[a-z][a-z0-9-]*(?:[\s/][^<>]*)?>~i', $value) === 1;
    }

    private static function textToHtml(string $text): string
    {
        $paragraphs = preg_split('/\n{2,}/', $text) ?: [];

        return implode('', array_map(
            static fn (string $p): string => '<p>'.str_replace("\n", '<br>', htmlspecialchars($p, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8')).'</p>',
            array_filter($paragraphs, static fn (string $p): bool => trim($p) !== ''),
        ));
    }
}
