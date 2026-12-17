<?php

declare(strict_types=1);

namespace Tests\Feature\Phase2;

use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Paper 9, phase 2: the customer account surface is gone - the route, the controller, the service, the view and the
 * language file - and nothing in the application still names the role that carried it.
 *
 * The data is not asserted here on purpose: removing a real account is the owner's decision and is done by
 * accounts:disposition, never by a test.
 */
class CustomerAccountsRemovedTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_client_account_routes_do_not_exist(): void
    {
        $this->assertFalse(Route::has('admin.clients.create'));
        $this->assertFalse(Route::has('admin.clients.store'));

        $this->get('/admin/clients/create')->assertNotFound();
        $this->post('/admin/clients', [])->assertNotFound();
    }

    public function test_no_file_in_the_application_resources_or_database_mentions_the_removed_role(): void
    {
        $offenders = [];

        foreach (['app', 'resources', 'database'] as $directory) {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($directory)));

            foreach ($iterator as $file) {
                if (! $file->isFile() || ! in_array($file->getExtension(), ['php', 'blade'], true)) {
                    continue;
                }

                if (str_contains((string) file_get_contents($file->getPathname()), 'stakeholder')) {
                    $offenders[] = str_replace(base_path().'/', '', $file->getPathname());
                }
            }
        }

        $this->assertSame([], $offenders, "These files still name the removed role:\n".implode("\n", $offenders));
    }

    public function test_the_role_enum_has_exactly_the_five_cases(): void
    {
        $values = array_map(static fn (UserRole $role): string => $role->value, UserRole::cases());

        $this->assertSame([
            'owner', 'technical_team_manager', 'operations_team_manager', 'technical_team_member', 'operations_team_member',
        ], $values);
    }
}
