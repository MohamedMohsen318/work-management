<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Content\RichText;
use DOMDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The allow-list behind every description (App\Services\Content\RichText). Pure functions: no database needed. */
class RichTextTest extends TestCase
{
    /** Every element, attribute and URL in $html must be one the helper is allowed to produce. */
    private function assertOnlyAllowedMarkup(?string $html): void
    {
        if ($html === null || $html === '') {
            $this->addToAssertionCount(1);

            return;
        }

        $allowed = array_merge(RichText::ALLOWED_ELEMENTS, ['a']);
        $doc = new DOMDocument;
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>', LIBXML_NOERROR | LIBXML_NOWARNING);

        foreach ($doc->getElementsByTagName('*') as $element) {
            $name = strtolower($element->nodeName);

            if (in_array($name, ['html', 'body'], true)) {
                continue;
            }

            $this->assertContains($name, $allowed, "Element <$name> must not survive in: $html");

            foreach ($element->attributes as $attribute) {
                $this->assertSame('a', $name, "Attribute {$attribute->name} on <$name> must not survive in: $html");
                $this->assertContains($attribute->name, ['href', 'rel', 'target'], "Attribute {$attribute->name} must not survive in: $html");

                if ($attribute->name === 'href') {
                    $this->assertMatchesRegularExpression('~^(https?://|mailto:)~i', $attribute->value, "href must be http(s) or mailto in: $html");
                }
            }
        }
    }

    public function test_script_tags_are_removed_together_with_their_content(): void
    {
        foreach (['<p>a</p><script>alert(1)</script>', '<script>alert(1)</script><p>a</p>', '<p>a<script>alert(1)</script></p>'] as $input) {
            $clean = RichText::sanitize($input);

            $this->assertStringNotContainsString('script', $clean);
            $this->assertStringNotContainsString('alert', $clean);
            $this->assertStringContainsString('<p>a', $clean);
        }
    }

    public function test_event_handler_attributes_are_removed(): void
    {
        $clean = RichText::sanitize('<p onclick="a()">x<img src=x onerror=alert(1)></p><strong onmouseover="b()">y</strong>');

        $this->assertStringNotContainsString('onerror', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('onmouseover', $clean);
        $this->assertStringNotContainsString('<img', $clean);
        $this->assertSame('<p>x</p><strong>y</strong>', $clean);
    }

    /** @return array<string, array{string}> */
    public static function dangerousHrefs(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'mixed case' => ['JaVaScRiPt:alert(1)'],
            'leading space' => [' javascript:alert(1)'],
            'tab inside' => ["java\tscript:alert(1)"],
            'entity tab' => ['java&#x09;script:alert(1)'],
            'entity letter' => ['jav&#x61;script:alert(1)'],
            'vbscript' => ['vbscript:msgbox(1)'],
            'data html' => ['data:text/html;base64,PHNjcmlwdD4='],
            'protocol relative' => ['//evil.example/x'],
            'relative' => ['/relative/path'],
        ];
    }

    #[DataProvider('dangerousHrefs')]
    public function test_dangerous_link_targets_are_removed_but_the_link_text_stays(string $href): void
    {
        $clean = RichText::sanitize('<p><a href="'.$href.'">click me</a></p>');

        $this->assertStringContainsString('click me', $clean);
        $this->assertStringNotContainsString('href=', $clean);
        $this->assertStringNotContainsStringIgnoringCase('javascript', $clean);
        $this->assertStringNotContainsString('data:', $clean);
        $this->assertStringNotContainsString('evil.example', $clean);
        $this->assertOnlyAllowedMarkup($clean);
    }

    public function test_iframes_are_removed(): void
    {
        $clean = RichText::sanitize('<p>a</p><iframe src="https://evil.example"></iframe><iframe srcdoc="<script>alert(1)</script>"></iframe><p>b</p>');

        $this->assertStringNotContainsString('iframe', $clean);
        $this->assertStringNotContainsString('evil.example', $clean);
        $this->assertSame('<p>a</p><p>b</p>', $clean);
    }

    public function test_style_tags_are_removed_together_with_their_css(): void
    {
        foreach (['<style>p{background:url(//evil.example)}</style><p>ok</p>', '<p>ok</p><style>@import "https://evil.example/x.css";</style>'] as $input) {
            $clean = RichText::sanitize($input);

            $this->assertSame('<p>ok</p>', $clean);
        }
    }

    public function test_style_class_id_and_data_attributes_are_removed(): void
    {
        $this->assertSame('<p>t</p>', RichText::sanitize('<p style="color:red" class="x" id="y" data-x="1" dir="rtl" title="t">t</p>'));
        $this->assertSame('<p>t</p>', RichText::sanitize('<p style="background:url(javascript:alert(1))">t</p>'));
    }

    public function test_normal_formatting_survives_a_round_trip(): void
    {
        $html = '<h2>Title</h2><h3>Sub</h3><p><strong>b</strong> <em>i</em> <u>u</u> <s>s</s> <code>c</code></p>'
            .'<ul><li>a</li><li>b</li></ul><ol><li>c</li></ol><blockquote><p>q</p></blockquote><pre><code>x = 1</code></pre>'
            .'<p>line<br>break</p>';

        $this->assertSame($html, RichText::sanitize($html));

        // A link keeps its href and gets the forced attributes (their order is the sanitizer's business).
        $link = RichText::sanitize($html.'<p><a href="https://example.com/a?x=1&amp;y=2">link</a></p>');

        $this->assertStringStartsWith($html.'<p><a href="https://example.com/a?x=1&amp;y=2"', $link);
        $this->assertStringContainsString('rel="noopener noreferrer nofollow"', $link);
        $this->assertStringContainsString('target="_blank"', $link);
        $this->assertStringEndsWith('>link</a></p>', $link);
    }

    public function test_links_always_open_safely_and_only_http_https_and_mailto_survive(): void
    {
        $clean = RichText::sanitize('<p><a href="https://ok.example" target="_self" rel="opener" onclick="x()">a</a> <a href="mailto:me@example.test">m</a></p>');

        $this->assertSame(2, substr_count($clean, 'rel="noopener noreferrer nofollow"'));
        $this->assertSame(2, substr_count($clean, 'target="_blank"'));
        $this->assertStringContainsString('href="https://ok.example"', $clean);
        $this->assertStringContainsString('href="mailto:me@example.test"', $clean);
        $this->assertStringNotContainsString('_self', $clean);
        $this->assertStringNotContainsString('opener"', str_replace('noopener', '', $clean));
    }

    /** @return array<string, array{string}> */
    public static function hostilePayloads(): array
    {
        $payloads = [
            '<script>alert(1)</script>', '<img src=x onerror=alert(1)>', '<svg/onload=alert(1)>', '<body onload=alert(1)>',
            '<iframe srcdoc="<script>alert(1)</script>"></iframe>', '<a href="javascript:alert(1)">x</a>', '<a href="&#106;avascript:alert(1)">x</a>',
            '<a href="jav&#x0A;ascript:alert(1)">x</a>', '<a href=\'https://x.example" onmouseover="alert(1)\'>t</a>',
            '<a href="data:text/html,<script>alert(1)</script>">x</a>', '<p style="background:url(javascript:alert(1))">x</p>',
            '<form action="javascript:alert(1)"><button>x</button></form>', '<math><mi xlink:href="javascript:alert(1)">x</mi></math>',
            '<details open ontoggle=alert(1)>x</details>', '<video><source onerror=alert(1)></video>', '<input autofocus onfocus=alert(1)>',
            '<object data="javascript:alert(1)"></object>', '<embed src="javascript:alert(1)">', '<base href="https://evil.example/">',
            '<link rel="stylesheet" href="https://evil.example/x.css">', '<style>@import "https://evil.example/x.css";</style>',
            '<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>', '&#60;script&#62;alert(1)&#60;/script&#62;', '<p>&#x3C;img src=x onerror=alert(1)&#x3E;</p>',
            '<p>"><script>alert(1)</script></p>', '<<script>alert(1)//<</script>', '<scr<script>ipt>alert(1)</scr</script>ipt>', '<p><b><i>unclosed',
            '<table><tr><td onclick=alert(1)>x</td></tr></table>', '<noscript><p title="</noscript><img src=x onerror=alert(1)>">',
            '<textarea><script>alert(1)</script></textarea>', '<xmp><script>alert(1)</script></xmp>', '<template><script>alert(1)</script></template>',
            '<p>a</p><!--[if IE]><script>alert(1)</script><![endif]-->', '<![CDATA[<script>alert(1)</script>]]>', '<?php echo 1 ?>',
            '<meta http-equiv=refresh content="0;url=//evil.example">', '<h2 onclick=x>h</h2><blockquote cite="javascript:alert(1)">q</blockquote>',
            '<code onclick=x>c</code><pre style=x>p</pre>', '<ul><li onclick=x>a</li></ul>', '<br onclick=x>', '<audio src=x onerror=alert(1)>',
            '<marquee onstart=alert(1)>x</marquee>', '<isindex action=javascript:alert(1)>',
        ];

        return array_combine(array_map(fn (string $p): string => substr($p, 0, 60), $payloads), array_map(fn (string $p): array => [$p], $payloads));
    }

    #[DataProvider('hostilePayloads')]
    public function test_hostile_input_only_ever_produces_allowed_markup(string $payload): void
    {
        $this->assertOnlyAllowedMarkup(RichText::sanitize($payload));
        $this->assertOnlyAllowedMarkup(RichText::render($payload));
    }

    #[DataProvider('hostilePayloads')]
    public function test_sanitising_twice_gives_the_same_result(string $payload): void
    {
        $once = RichText::sanitize($payload);

        $this->assertSame($once, RichText::sanitize($once));
    }

    /** @return array<string, array{string}> */
    public static function editorOutputs(): array
    {
        return [
            'paragraph with marks' => ['<p>Hello <strong>bold</strong> and <em>italic</em></p>'],
            'nested lists' => ['<ul><li>a<ul><li>n</li></ul></li></ul>'],
            'unknown tags' => ['<div><b>t</b></div>'],
            'arabic' => ['<p>مرحبا <strong>بالعالم</strong></p>'],
            'symbols' => ['<p>a &lt; b &amp;&amp; c &gt; d = "e"</p>'],
            'plain text' => ["line1\nline2"],
        ];
    }

    #[DataProvider('editorOutputs')]
    public function test_normal_content_is_stable_when_saved_again(string $input): void
    {
        $once = RichText::sanitize($input);

        $this->assertSame($once, RichText::sanitize($once), 'saving an unchanged description must not change it (no spurious audit entries)');
    }

    /** @return array<string, array{?string}> */
    public static function blankInputs(): array
    {
        return [
            'null' => [null], 'empty' => [''], 'spaces' => ['   '], 'empty paragraph' => ['<p></p>'], 'break only' => ['<p><br></p>'],
            'nbsp' => ['<p>&nbsp;</p>'], 'empty list' => ['<ul><li></li></ul>'], 'script only' => ['<script>x</script>'],
            'zero width' => ["<p>\u{200B}</p>"], 'several empties' => ['<p> </p><p></p>'],
        ];
    }

    #[DataProvider('blankInputs')]
    public function test_an_editor_without_visible_text_is_null(?string $input): void
    {
        $this->assertNull(RichText::sanitize($input));
        $this->assertSame('', RichText::render($input));
    }

    public function test_the_digit_zero_is_content_not_blank(): void
    {
        $this->assertSame('<p>0</p>', RichText::sanitize('0'));
    }

    public function test_plain_text_becomes_escaped_paragraphs(): void
    {
        $this->assertSame('<p>line1<br>line2</p><p>para2</p>', RichText::sanitize("line1\nline2\n\npara2"));
        $this->assertSame('<p>a<br>b</p>', RichText::sanitize("a\r\nb"));
        $this->assertSame('<p>a &lt; b &amp; c &gt; d</p>', RichText::sanitize('a < b & c > d'));
    }

    public function test_the_text_of_unknown_tags_is_kept(): void
    {
        $clean = RichText::sanitize('<div><span>kept <b>bold</b></span></div><p>x</p>');

        $this->assertStringContainsString('kept', $clean);
        $this->assertStringContainsString('bold', $clean);
        $this->assertStringNotContainsString('<div', $clean);
        $this->assertStringNotContainsString('<span', $clean);
    }

    public function test_symbols_stay_searchable_instead_of_becoming_numeric_entities(): void
    {
        $clean = RichText::sanitize('<p>mail john@example.test about a=b and say "hi" it\'s (ok)</p><p><a href="mailto:john@example.test?subject=a=b">m</a></p>');

        $this->assertStringContainsString('john@example.test', $clean);
        $this->assertStringContainsString('a=b', $clean);
        $this->assertStringContainsString('"hi" it\'s (ok)', $clean);
        $this->assertStringNotContainsString('&#', $clean);
        $this->assertStringNotContainsString('<br />', RichText::sanitize('<p>a<br />b</p>'));
    }

    public function test_entities_that_were_typed_as_text_stay_text(): void
    {
        $this->assertSame('<p>1 &lt; 2 &amp;&amp; 3 &gt; 2</p>', RichText::sanitize('<p>1 &lt; 2 &amp;&amp; 3 &gt; 2</p>'));
        $this->assertStringNotContainsString('<script', RichText::sanitize('<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>'));
    }

    public function test_arabic_text_is_untouched(): void
    {
        $this->assertSame('<p>مرحبا بالعالم</p>', RichText::sanitize('<p>مرحبا بالعالم</p>'));
        $this->assertSame('<p>مرحبا</p>', RichText::sanitize('مرحبا'));
    }

    public function test_invalid_utf8_and_control_characters_are_removed(): void
    {
        $clean = RichText::sanitize("<p>bad \xC3\x28 utf8 and \x00 nul</p>");

        $this->assertTrue(mb_check_encoding($clean, 'UTF-8'));
        $this->assertStringNotContainsString("\x00", $clean);
    }

    public function test_huge_input_is_capped_instead_of_exhausting_memory(): void
    {
        $clean = RichText::sanitize('<p>'.str_repeat('a', 300000).'</p>');

        $this->assertLessThan(300000, strlen((string) $clean));
    }

    public function test_render_turns_legacy_plain_text_rows_into_paragraphs_and_line_breaks(): void
    {
        $this->assertSame('<p>one<br>two</p><p>three</p>', RichText::render("one\ntwo\n\nthree"));
        $this->assertSame('<p>a &lt; b</p>', RichText::render('a < b'));
    }

    public function test_render_sanitises_html_that_reached_the_database_some_other_way(): void
    {
        $html = RichText::render('<p>ok</p><script>alert(1)</script><img src=x onerror=alert(1)>');

        $this->assertSame('<p>ok</p>', $html);
    }

    public function test_plain_text_strips_every_tag_for_exports(): void
    {
        $this->assertSame("Hello World\n\n- a\n- b", RichText::plainText('<p>Hello <strong>World</strong></p><ul><li>a</li><li>b</li></ul>'));
        $this->assertSame("a\nb\n\nc", RichText::plainText('<p>a<br>b</p><p>c</p>'));
        $this->assertSame('R&D <x>', RichText::plainText('<p>R&amp;D &lt;x&gt;</p>'));
        $this->assertSame("one\ntwo\n\nthree", RichText::plainText("one\ntwo\n\nthree"));
        $this->assertSame("مرحبا\n\nعالم", RichText::plainText('<p>مرحبا</p><p>عالم</p>'));
        $this->assertSame('', RichText::plainText(null));
        $this->assertSame('', RichText::plainText('<p></p>'));
    }

    public function test_plain_text_never_contains_markup_from_html_input(): void
    {
        $text = RichText::plainText('<p>a</p><script>alert(1)</script><p><a href="https://x.example">link</a></p><img src=x onerror=alert(1)>');

        $this->assertDoesNotMatchRegularExpression('~</?[a-z][^>]*>~i', $text);
        $this->assertStringNotContainsString('alert', $text);
        $this->assertStringContainsString('link', $text);
    }

    public function test_sanitize_input_leaves_non_strings_to_the_validation_rules(): void
    {
        $this->assertSame(['x'], RichText::sanitizeInput(['x']));
        $this->assertNull(RichText::sanitizeInput(null));
        $this->assertSame(5, RichText::sanitizeInput(5));
        $this->assertSame('<p>x</p>', RichText::sanitizeInput('x'));
        $this->assertNull(RichText::sanitizeInput('<p></p>'));
    }
}
