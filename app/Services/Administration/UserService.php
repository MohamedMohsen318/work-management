<?php

declare(strict_types=1);

namespace App\Services\Administration;

use App\Services\Activity\ActivityRecorder;
use App\Enums\UserEventAction;
use App\Enums\UserRole;
use App\Services\Rules\LastAdminException;
use App\Services\Rules\TeamKindMismatchException;
use App\Jobs\SendWelcomeEmail;
use App\Models\Team;
use App\Models\User;
use App\Services\Teams\TeamKinds;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UserService
{
    public function __construct(private readonly ActivityRecorder $activity) {}

    /** @param array<string, mixed> $data name, username, email, password, team_id */
    public function register(array $data, string $locale): User
    {
        $user = DB::transaction(fn (): User => User::query()->create([
            'name' => $data['name'],
            'username' => strtolower((string) $data['username']),
            'email' => strtolower((string) $data['email']),
            'password' => $data['password'],
            'team_id' => $data['team_id'] ?? null,
            'role' => UserRole::OperationsTeamMember, // self-registration never grants more than a member of intake
            'locale' => $locale,
        ]));

        event(new Registered($user));
        SendWelcomeEmail::dispatch($user);
        Log::channel('domain')->info('User registered', ['user_id' => $user->id]);

        return $user;
    }

    /** @param array<string, mixed> $data name, locale, notify_by_email, password */
    public function updateProfile(User $user, array $data): User
    {
        $attributes = Arr::only($data, ['name', 'locale', 'notify_by_email']);

        if (! empty($data['password'])) {
            $attributes['password'] = $data['password'];
        }

        $user->update($attributes);

        return $user;
    }

    /**
     * Owner action: change role / team / active flag. The last active owner can never lose ownership, and a role must
     * agree with the kind of its team (one team per person, the owner team-less).
     *
     * @param  array{role: string, team_id?: int|null, is_active?: bool}  $data
     */
    public function updateAccess(User $target, array $data, User $actor): User
    {
        return DB::transaction(function () use ($target, $data, $actor): User {
            $newRole = UserRole::from($data['role']);
            $active = (bool) ($data['is_active'] ?? $target->is_active);
            $teamId = $data['team_id'] ?? null;
            $losesOwner = $target->role === UserRole::Owner && ($newRole !== UserRole::Owner || ! $active);

            if ($losesOwner && User::query()->active()->where('role', UserRole::Owner->value)->whereKeyNot($target->id)->lockForUpdate()->doesntExist()) {
                throw new LastAdminException;
            }

            $this->assertRoleFitsTeam($newRole, $teamId);

            $oldRole = $target->role;
            $target->update(['role' => $newRole, 'team_id' => $teamId, 'is_active' => $active]);

            if ($oldRole !== $newRole) {
                $this->activity->record($target, UserEventAction::RoleChanged, $actor, ['from' => $oldRole->value, 'to' => $newRole->value]);
            }

            return $target;
        });
    }

    /**
     * The agreement between a role and its team. It is enforced here and not by a CHECK, because a CHECK
     * cannot read another table: the owner belongs to no team, and a member of a kind belongs to a team of that kind.
     */
    private function assertRoleFitsTeam(UserRole $role, ?int $teamId): void
    {
        if ($role === UserRole::Owner) {
            if ($teamId !== null) {
                $named = Team::query()->find($teamId);

                throw new TeamKindMismatchException('owner', $named === null ? '' : (string) $named->name);
            }

            return;
        }

        $team = $teamId === null ? null : Team::query()->find($teamId);

        if ($team === null) {
            return; // a person may be created before being placed in a team
        }

        $kind = TeamKinds::ofUser(new User(['role' => $role]));

        if ($kind !== null && TeamKinds::ofTeam($team) !== $kind) {
            throw new TeamKindMismatchException($kind->value, (string) $team->name);
        }
    }
}
