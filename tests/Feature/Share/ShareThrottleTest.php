<?php

declare(strict_types=1);

namespace Tests\Feature\Share;

use App\Models\Ticket;
use App\Providers\TrustedProxies;
use App\Services\Tech\Tickets\TicketShareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The deployment half of the public page's limit: behind a reverse proxy every visitor looks like the
 * proxy, so thirty requests from anyone would block everybody. TRUSTED_PROXIES is the switch, and with nothing set a
 * forwarded address is ignored rather than believed.
 */
class ShareThrottleTest extends TestCase
{
    use RefreshDatabase;

    private function url(): string
    {
        return app(TicketShareService::class)->share(Ticket::factory()->create(), null, 'en')->url();
    }

    public function test_a_forwarded_address_is_ignored_when_no_proxy_is_trusted(): void
    {
        $this->assertNull(config('trustedproxy.proxies'), 'nothing is trusted out of the box');

        $url = $this->url();

        for ($i = 0; $i < 30; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.'.($i + 1)])
                ->get($url)->assertOk();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.250'])
            ->get($url)->assertStatus(429);
    }

    public function test_a_trusted_proxy_makes_the_limit_per_real_client(): void
    {
        config(['trustedproxy.proxies' => '*']);

        $url = $this->url();

        for ($i = 0; $i < 30; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.5'])
                ->get($url)->assertOk();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.5'])
            ->get($url)->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.6'])
            ->get($url)->assertOk();
    }

    public function test_the_setting_is_normalised(): void
    {
        $this->assertNull(TrustedProxies::normalise(null));
        $this->assertNull(TrustedProxies::normalise(''));
        $this->assertNull(TrustedProxies::normalise('   '));
        $this->assertNull(TrustedProxies::normalise(','));
        $this->assertNull(TrustedProxies::normalise(['10.0.0.1']), 'only the config file string is accepted');
        $this->assertSame('*', TrustedProxies::normalise('*'));
        $this->assertSame(['10.0.0.1', '10.0.0.2'], TrustedProxies::normalise('10.0.0.1, 10.0.0.2'));
        $this->assertSame(['10.0.0.1'], TrustedProxies::normalise(' 10.0.0.1 , '));
    }

    public function test_the_shipped_default_trusts_no_proxy(): void
    {
        $config = require config_path('trustedproxy.php');

        $this->assertArrayHasKey('proxies', $config);
        $this->assertNull(TrustedProxies::normalise($config['proxies']));
    }
}
