<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Policies\TicketPolicy;
use App\Services\Tech\Tickets\TicketPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\Support\QaWorld;
use Tests\TestCase;

class TicketPolicyTest extends TestCase
{
    use RefreshDatabase;

    private const MANAGERS = ['admin', 'pm'];

    private const INVOLVED = ['admin', 'pm', 'creator', 'assignee'];

    private const STAFF_IN_SCOPE = ['admin', 'pm', 'creator', 'assignee', 'teammate', 'follower'];

    private function user(QaWorld $w, string $role): User
    {
        return match ($role) {
            'outsider' => $w->outsider,
            'follower' => $w->follower,
            default => $w->{$role},
        };
    }

    /** @param array<string, list<string>> $matrix ability => roles that are allowed */
    private function assertMatrix(QaWorld $w, TicketStatus $status, array $matrix): void
    {
        $w->ticket->forceFill(['status' => $status])->save();

        foreach ($matrix as $ability => $allowed) {
            foreach (QaWorld::ROLES as $role) {
                $argument = in_array($ability, ['viewAny', 'create'], true) ? Ticket::class : $w->ticket->fresh();

                $this->assertSame(
                    in_array($role, $allowed, true),
                    Gate::forUser($this->user($w, $role))->allows($ability, $argument),
                    "{$role} / {$ability} / {$status->value}",
                );
            }
        }
    }

    public function test_every_ability_for_every_role_on_an_open_ticket(): void
    {

        $this->assertMatrix(QaWorld::build(), TicketStatus::Open, [
            'viewAny' => QaWorld::ROLES,
            'create' => ['admin', 'ops_pm', 'follower', 'outsider'],
            'view' => [...self::STAFF_IN_SCOPE, 'follower'],
            'viewInternal' => self::STAFF_IN_SCOPE,
            'update' => ['admin', 'pm', 'assignee'],
            'changeStatus' => ['admin', 'pm'],
            'resolve' => ['admin', 'pm'],
            'attach' => ['admin', 'pm', 'assignee'],
            'comment' => self::STAFF_IN_SCOPE,
            'follow' => self::STAFF_IN_SCOPE,
            'remind' => self::STAFF_IN_SCOPE,
            'delete' => ['admin'],
            'share' => ['admin'],
            'publish' => [],
            'archive' => [],
            'unarchive' => [],
        ]);
    }

    public function test_the_status_bound_abilities(): void
    {
        $w = QaWorld::build();

        $this->assertMatrix($w, TicketStatus::Draft, ['publish' => ['admin', 'creator'], 'resolve' => [], 'share' => []]);
        $this->assertMatrix($w, TicketStatus::Resolved, ['archive' => ['admin', 'pm'], 'unarchive' => [], 'publish' => []]);
        $this->assertMatrix($w, TicketStatus::Archived, ['unarchive' => ['admin', 'pm'], 'archive' => [], 'resolve' => []]);
    }

    public function test_building_the_page_permissions_costs_a_flat_number_of_queries(): void
    {
        $w = QaWorld::build();

        foreach (QaWorld::ROLES as $role) {
            $user = $this->user($w, $role);
            $ticket = $w->ticket->fresh();

            DB::flushQueryLog();
            DB::enableQueryLog();
            TicketPermissions::for($user, $ticket, app(TicketPolicy::class));
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            $this->assertLessThanOrEqual(7, $count, "{$role} ran {$count} queries");
        }
    }
}
