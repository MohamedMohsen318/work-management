<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\UserRole;
use App\Jobs\SendWelcomeEmail;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;

class ClientAccountService
{
    /** registration is invite-only: only an admin reaches this, and the account is always a stakeholder */
    public function create(array $data): User
    {
        $user = User::query()->create($this->accountFields($data));

        event(new Registered($user));
        SendWelcomeEmail::dispatch($user);
        Log::channel('domain')->info('Client account created by an admin', ['user_id' => $user->id]);

        return $user;
    }

    protected function accountFields(array $data): array
    {
        return [
            'name' => $data['name'],
            'username' => strtolower($data['username']),
            'email' => strtolower($data['email']),
            'password' => $data['password'],
            'team_id' => $data['team_id'] ?? null,
            'role' => UserRole::Stakeholder,
            'locale' => App::currentLocale(),
        ];
    }
}
