<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Sprint;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * One search over tickets, tasks, sprints and (only for who may list users) users.
 * Results stay grouped: every group has its own items (capped) and its real total.
 * Tasks and sprints are limited to what the person may see (visibleTo). Tickets have no team scope yet (T-01);
 * add it here when Ticket::visibleTo exists.
 */
class SearchService
{
    public const MIN_LENGTH = 2;

    public const PER_GROUP = 10;

    /**
     * @return array{
     *     term: string,
     *     tickets: array{items: Collection<int, Ticket>, total: int},
     *     tasks: array{items: Collection<int, Task>, total: int},
     *     sprints: array{items: Collection<int, Sprint>, total: int}|null,
     *     users: array{items: Collection<int, User>, total: int}|null,
     *     total: int
     * }
     */
    public function search(string $term, User $actor): array
    {
        $term = trim($term);

        // Same matching rules as the list filters (reference, title, description).
        $tickets = Ticket::query()->filter(['q' => $term]);
        $tasks = Task::query()->visibleTo($actor)->filter(['q' => $term]);

        $result = [
            'term' => $term,
            'tickets' => [
                'items' => (clone $tickets)->with('team')->latest('updated_at')->latest('id')->limit(self::PER_GROUP)->get(),
                'total' => (clone $tickets)->count(),
            ],
            'tasks' => [
                'items' => (clone $tasks)->with('team')->latest('updated_at')->latest('id')->limit(self::PER_GROUP)->get(),
                'total' => (clone $tasks)->count(),
            ],
            'sprints' => null,
            'users' => null,
        ];

        // Same rule as the Sprints screen (SprintPolicy::viewAny) and the same matching as its list filter.
        if ($actor->can('viewAny', Sprint::class)) {
            $sprints = Sprint::query()->visibleTo($actor)->filter(['q' => $term]);

            $result['sprints'] = [
                'items' => (clone $sprints)->with('team')->latest('start_date')->latest('id')->limit(self::PER_GROUP)->get(),
                'total' => (clone $sprints)->count(),
            ];
        }

        // Same rule as the Users screen (UserPolicy::viewAny): only who may list users may find them.
        if ($actor->can('viewAny', User::class)) {
            $users = User::query()->where(fn ($q) => $q
                ->where('name', 'like', "%{$term}%")
                ->orWhere('username', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%"));

            $result['users'] = [
                'items' => (clone $users)->with('team')->orderBy('name')->limit(self::PER_GROUP)->get(),
                'total' => (clone $users)->count(),
            ];
        }

        $result['total'] = $result['tickets']['total'] + $result['tasks']['total'] + ($result['sprints']['total'] ?? 0) + ($result['users']['total'] ?? 0);

        return $result;
    }
}
