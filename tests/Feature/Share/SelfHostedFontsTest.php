<?php

declare(strict_types=1);

namespace Tests\Feature\Share;

use App\Models\Ticket;
use App\Services\Tech\Tickets\TicketShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** G-6: a customer visit loads no third-party asset, so both font families are served by this site. */
class SelfHostedFontsTest extends TestCase
{
    use RefreshDatabase;

    private function page(): string
    {
        $link = app(TicketShareService::class)->share(Ticket::factory()->create(), null, 'en');

        return $this->get($link->url())->assertOk()->getContent();
    }

    public function test_the_page_never_calls_a_font_cdn(): void
    {
        $html = $this->page();

        $this->assertStringNotContainsString('fonts.googleapis.com', $html);
        $this->assertStringNotContainsString('fonts.gstatic.com', $html);
        $this->assertStringNotContainsString('//fonts.', $html);
    }

    public function test_the_page_loads_no_third_party_asset_at_all(): void
    {
        $html = $this->page();

        preg_match_all('#(?:href|src)="(https?://[^"]+)"#', $html, $matches);

        $this->assertSame([], array_values(array_filter(
            $matches[1],
            fn (string $url): bool => ! str_starts_with($url, (string) config('app.url')),
        )), 'the client page may load only its own assets');
    }

    public function test_the_font_files_ship_with_the_app_and_are_woff2(): void
    {
        $css = (string) file_get_contents(public_path('css/public-fonts.css'));

        preg_match_all("#url\('\.\./fonts/([^']+)'\)#", $css, $matches);
        $files = $matches[1];

        $this->assertNotEmpty($files, 'the stylesheet names the font files');
        $this->assertContains('inter-latin-400.woff2', $files);
        $this->assertContains('tajawal-arabic-400.woff2', $files);

        foreach ($files as $file) {
            $path = public_path('fonts/'.$file);

            $this->assertFileExists($path);
            $this->assertSame('wOF2', substr((string) file_get_contents($path), 0, 4), "{$file} is a woff2 file");
        }
    }

    public function test_the_public_layout_links_the_local_stylesheet(): void
    {
        $html = $this->page();

        $this->assertStringContainsString('css/public-fonts.css', $html);
        $this->assertStringContainsString('fonts/inter-latin-400.woff2', $html);
    }
}
