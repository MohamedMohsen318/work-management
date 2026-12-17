<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use App\Http\Middleware\EnsureNotGuest;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Defaults that matter on a live server, read from the files so a developer's own .env cannot change the result. */
class ProductionConfigurationTest extends TestCase
{
    use RefreshDatabase;

    private function source(string $file): string
    {
        return (string) file_get_contents(base_path($file));
    }

    // ------------------------------------------------------------ safe defaults

    public function test_the_framework_defaults_are_the_production_ones(): void
    {
        $app = $this->source('config/app.php');

        $this->assertStringContainsString("'env' => env('APP_ENV', 'production')", $app);
        $this->assertStringContainsString("'debug' => (bool) env('APP_DEBUG', false)", $app);

        $session = $this->source('config/session.php');

        $this->assertStringContainsString("'http_only' => env('SESSION_HTTP_ONLY', true)", $session);
        $this->assertStringContainsString("'same_site' => env('SESSION_SAME_SITE', 'lax')", $session);
        $this->assertStringContainsString("'driver' => env('SESSION_DRIVER', 'database')", $session);

        $this->assertStringContainsString("env('CACHE_STORE', 'database')", $this->source('config/cache.php'));
    }

    public function test_the_demo_switches_are_off_unless_somebody_turns_them_on(): void
    {
        $config = $this->source('config/demo.php');

        $this->assertStringContainsString("(bool) env('DEMO_ACCOUNTS', false)", $config);

        // The visitor card is gone by decision, and its flag is hard false rather than env-read: nothing in the
        // environment can turn it back on (config/demo.php says why).
        $this->assertStringContainsString("'guest_enabled' => false", $config);
        $this->assertStringNotContainsString("env('DEMO_GUEST_ENABLED'", $config);

        $example = $this->source('.env.example');

        $this->assertMatchesRegularExpression('/^DEMO_ACCOUNTS=false$/m', $example);
        $this->assertMatchesRegularExpression('/^DEMO_ACCOUNTS_PASSWORD=$/m', $example);
        // the visitor's two lines stay in the example, off and empty, even though nothing reads them any more
        $this->assertMatchesRegularExpression('/^DEMO_GUEST_ENABLED=false$/m', $example);
        $this->assertMatchesRegularExpression('/^DEMO_GUEST_PASSWORD=$/m', $example);
    }

    public function test_no_password_is_written_in_the_visitor_account_code(): void
    {
        $this->assertStringContainsString("'password' => env('DEMO_GUEST_PASSWORD')", $this->source('config/demo_guest.php'));
        $this->assertDoesNotMatchRegularExpression("/'password'\\s*=>\\s*'[^']+'/", $this->source('config/demo_guest.php'));
        $this->assertDoesNotMatchRegularExpression("/'password'\\s*=>\\s*'[^']+'/", $this->source('database/seeders/DemoGuestSeeder.php'));
    }

    public function test_the_env_example_holds_no_secret_and_documents_the_production_values(): void
    {
        $example = $this->source('.env.example');

        $this->assertMatchesRegularExpression('/^APP_KEY=$/m', $example);
        $this->assertDoesNotMatchRegularExpression('/^DB_PASSWORD=.+$/m', $example);
        $this->assertDoesNotMatchRegularExpression('/^MAIL_PASSWORD=(?!null$).+$/m', $example);

        foreach (['APP_ENV=production', 'APP_DEBUG=false', 'SESSION_SECURE_COOKIE=true', 'TRUSTED_PROXIES=', 'SECURITY_HSTS=true', 'QUEUE_AFTER_COMMIT=true'] as $line) {
            $this->assertStringContainsString($line, $example);
        }

        $this->assertStringContainsString('/.env', $this->source('.gitignore'));
    }

    // ------------------------------------------------------------ nothing extra is exposed

    public function test_the_built_in_storage_routes_are_not_registered(): void
    {
        $this->assertStringContainsString("'serve' => false", $this->source('config/filesystems.php'));

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $this->assertStringStartsNotWith('storage/', $route->uri(), 'a /storage route is registered');
        }

        $this->get('/storage/anything.txt')->assertNotFound();
        $this->put('/storage/anything.txt', [])->assertNotFound();
    }

    public function test_the_health_route_answers_without_a_session(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_attachments_live_on_a_private_disk(): void
    {
        $this->assertSame('private', config('filesystems.disks.attachments.visibility'));
        $this->assertStringContainsString('storage_path(\'app/attachments\')', $this->source('config/filesystems.php'));
    }

    // ------------------------------------------------------------ the shared files the delivery relies on

    public function test_the_new_middleware_is_registered(): void
    {
        $kernel = app(Kernel::class);

        $this->assertContains(EnsureNotGuest::class, $kernel->getMiddlewareGroups()['web']);
        $this->assertContains(EnsureUserIsActive::class, $kernel->getMiddlewareGroups()['web']);
        $this->assertContains(SecurityHeaders::class, $kernel->getGlobalMiddleware());
    }
}
