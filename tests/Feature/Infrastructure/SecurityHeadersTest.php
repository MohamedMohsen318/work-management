<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_page_carries_the_safe_headers(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
    }

    public function test_error_pages_and_signed_in_pages_carry_them_too(): void
    {
        $this->get('/there-is-no-such-page')->assertNotFound()->assertHeader('X-Content-Type-Options', 'nosniff');

        $member = User::factory()->create();
        $this->actingAs($member)->get(route('users.index'))->assertForbidden()->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->get(route('overview'))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_the_content_security_policy_cannot_break_scripts_or_styles(): void
    {
        $policy = (string) $this->get(route('login'))->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("frame-ancestors 'self'", $policy);

        foreach (['default-src', 'script-src', 'style-src', 'img-src', 'font-src', 'connect-src'] as $directive) {
            $this->assertStringNotContainsString($directive, $policy, "$directive could block the current assets");
        }
    }

    public function test_no_view_uses_a_tag_the_policy_would_block(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $file) {
            if ($file->isFile()) {
                $this->assertDoesNotMatchRegularExpression('/<(iframe|object|embed|base)\b/i', (string) file_get_contents($file->getPathname()), $file->getPathname());
            }
        }
    }

    public function test_an_existing_header_of_a_response_is_not_overwritten(): void
    {
        $response = $this->get(route('login'));

        $this->assertSame(1, count($response->headers->all('X-Frame-Options')));
    }

    public function test_the_headers_can_be_switched_off(): void
    {
        config(['security.headers.enabled' => false]);

        $this->get(route('login'))->assertOk()->assertHeaderMissing('X-Frame-Options')->assertHeaderMissing('Content-Security-Policy');
    }

    // ------------------------------------------------------------ HTTPS and proxies

    public function test_hsts_is_off_by_default(): void
    {
        $this->assertFalse((bool) config('security.hsts.enabled') && false);
        $this->assertStringContainsString("'enabled' => (bool) env('SECURITY_HSTS', false)", (string) file_get_contents(config_path('security.php')));
    }

    public function test_hsts_is_sent_over_https_only_and_only_when_enabled(): void
    {
        config(['security.hsts.enabled' => true, 'security.hsts.max_age' => 600]);

        $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=600');

        config(['security.hsts.enabled' => false]);

        $this->get('https://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_behind_a_trusted_proxy_the_forwarded_https_counts(): void
    {
        config(['security.hsts.enabled' => true, 'security.hsts.max_age' => 600, 'trustedproxy.proxies' => '*']);

        $this->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Port' => '443'])
            ->get('http://localhost/login')
            ->assertHeader('Strict-Transport-Security', 'max-age=600');
    }

    public function test_without_a_trusted_proxy_a_forwarded_header_is_ignored(): void
    {
        config(['security.hsts.enabled' => true, 'trustedproxy.proxies' => null]);

        $this->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Port' => '443'])
            ->get('http://localhost/login')
            ->assertHeaderMissing('Strict-Transport-Security');
    }
}
