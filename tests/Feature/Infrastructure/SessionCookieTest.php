<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SessionCookieTest extends TestCase
{
    use EvaluatesConfig, RefreshDatabase;

    private function cookieIsSecureIn(string $environment): bool
    {
        config(['session' => array_merge(
            $this->configUnder('session', ['APP_ENV' => $environment, 'SESSION_SECURE_COOKIE' => null]),
            ['driver' => 'array'],
        )]);

        $response = $this->get(route('login'))->assertOk();
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === config('session.cookie'));

        $this->assertNotNull($cookie, 'the session cookie is missing');

        return $cookie->isSecure();
    }

    public function test_the_cookie_is_https_only_in_production(): void
    {
        $this->assertTrue($this->cookieIsSecureIn('production'));
    }

    public function test_the_cookie_also_works_over_http_locally(): void
    {
        $this->assertFalse($this->cookieIsSecureIn('local'));
    }
}
