<?php

declare(strict_types=1);

namespace App\Services\Content;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * The ONE place that decides what rich text may contain.
 *
 *  - sanitize(): used when a description is written (FormRequest + Service). Returns clean HTML, or null when
 *    there is no visible text (an empty editor produces "<p></p>").
 *  - render():   used when a description is shown (only through <x-rich-text>). Same rules, plus legacy rows that
 *    were stored as plain text are turned into paragraphs / <br>.
 *  - plainText(): tags stripped, for exports and excerpts; never carries HTML.
 *
 * Never trust the editor: everything goes through the allow-list below, whatever the client sent.
 */
final class RichText
{
    /** Elements that survive, without any attribute. */
    public const ALLOWED_ELEMENTS = ['p', 'br', 'strong', 'em', 'u', 's', 'ul', 'ol', 'li', 'h2', 'h3', 'blockquote', 'code', 'pre'];

    /** <a> keeps only href, and only with one of these schemes (no relative links, no javascript:/data:). */
    public const LINK_SCHEMES = ['http', 'https', 'mailto'];

    /** Removed together with their content. Any other unknown element only loses its tag (its text stays). */
    private const DROPPED_ELEMENTS = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'noscript', 'template',
        'svg', 'math', 'title', 'head', 'link', 'meta', 'base', 'textarea', 'select', 'option', 'button', 'input',
        'form', 'audio', 'video', 'source', 'canvas', 'img', 'picture', 'map', 'area', 'dialog', 'noembed', 'noframes',
    ];

    /** Characters kept from one input; the editor's own limit (max:20000) is checked on the CLEAN result. */
    private const MAX_INPUT = 200_000;

    private static ?HtmlSanitizer $sanitizer = null;

    /** Clean HTML for storage, or null when nothing visible is left. */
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

    /** For FormRequests: sanitises strings and leaves anything else untouched, so the "string" rule still reports it. */
    public static function sanitizeInput(mixed $value): mixed
    {
        return is_string($value) ? self::sanitize($value) : $value;
    }

    /** Safe HTML for display ('' when empty). Handles rows stored as plain text before the editor existed. */
    public static function render(?string $stored): string
    {
        return self::sanitize($stored) ?? '';
    }

    /** Visible text only: paragraphs are separated by a blank line, list items get a "- " prefix, entities are decoded. */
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

    /** True when the markup has no visible text (e.g. "<p></p>", "<p><br></p>", "<ul><li></li></ul>"). */
    public static function isBlank(string $html): bool
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace('/[\s\x{00A0}\x{200B}-\x{200D}\x{2060}\x{FEFF}]+/u', '', $text) === '';
    }

    /** HTML -> allow-listed HTML in one canonical form, so that sanitize(sanitize($x)) === sanitize($x). */
    private static function cleanHtml(string $html): string
    {
        // Elements whose body is raw text (CSS, JS...) would otherwise leak as visible text once their tag is removed.
        $html = (string) preg_replace('~<(style|title|textarea|noscript|noembed|noframes|xmp|template)\b[^>]*>.*?</\1\s*>~is', '', $html);

        $clean = self::tidy(self::sanitizer()->sanitize($html));

        // Only blocked tags were left (e.g. "<div><b>text</b></div>"): keep the invariant "stored HTML contains a tag".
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

    /** Invalid UTF-8 and control characters out, line endings unified, length capped. */
    private static function normalize(string $value): string
    {
        $value = mb_scrub($value, 'UTF-8');
        $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        return trim(mb_substr($value, 0, self::MAX_INPUT));
    }

    /** Text that contains something shaped like a tag is treated as HTML; everything else is plain text. */
    private static function looksLikeHtml(string $value): bool
    {
        return preg_match('~</?[a-z][a-z0-9-]*(?:[\s/][^<>]*)?>~i', $value) === 1;
    }

    /** Plain text -> paragraphs (blank line) and <br> (single line break), everything escaped. */
    private static function textToHtml(string $text): string
    {
        $paragraphs = preg_split('/\n{2,}/', $text) ?: [];

        return implode('', array_map(
            static fn (string $p): string => '<p>'.str_replace("\n", '<br>', htmlspecialchars($p, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8')).'</p>',
            array_filter($paragraphs, static fn (string $p): bool => trim($p) !== ''),
        ));
    }
}
