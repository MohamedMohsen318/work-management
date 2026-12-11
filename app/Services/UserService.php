<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Enums\UserRole;
use App\Exceptions\LastAdminException;
use App\Jobs\SendWelcomeEmail;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UserService
{
    public function __construct(private readonly ActivityLogService $activity) {}

    /** @param array<string, mixed> $data name, username, email, password, team_id */
    public function register(array $data, string $locale): User
    {
        $user = DB::transaction(fn (): User => User::query()->create([
            'name' => $data['name'],
            'username' => strtolower((string) $data['username']),
            'email' => strtolower((string) $data['email']),
            'password' => $data['password'],
            'team_id' => $data['team_id'] ?? null,
            'role' => UserRole::TeamMember, // self-registration never grants more than the lowest working role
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
     * Admin action: change role / team / active flag. The last active admin can never lose admin rights.
     *
     * @param  array{role: string, team_id?: int|null, is_active?: bool}  $data
     */
    public function updateAccess(User $target, array $data, User $actor): User
    {
        return DB::transaction(function () use ($target, $data, $actor): User {
            $newRole = UserRole::from($data['role']);
            $active = (bool) ($data['is_active'] ?? $target->is_active);
            $losesAdmin = $target->role->isAdmin() && (! $newRole->isAdmin() || ! $active);

            if ($losesAdmin && User::query()->active()->where('role', UserRole::Admin->value)->whereKeyNot($target->id)->lockForUpdate()->doesntExist()) {
                throw new LastAdminException;
            }

            $oldRole = $target->role;
            $target->update(['role' => $newRole, 'team_id' => $data['team_id'] ?? null, 'is_active' => $active]);

            if ($oldRole !== $newRole) {
                $this->activity->log($target, ActivityEvent::RoleChanged, ['from' => $oldRole->value, 'to' => $newRole->value], causer: $actor);
            }

            return $target;
        });
    }
}
