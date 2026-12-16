<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\AuthorizationServiceProvider;
use App\Providers\ModelServiceProvider;
use App\Providers\NotificationEventServiceProvider;
use App\Providers\PasswordRulesServiceProvider;
use App\Providers\PresentationServiceProvider;

return [
    AppServiceProvider::class,
    ModelServiceProvider::class,
    AuthorizationServiceProvider::class,
    NotificationEventServiceProvider::class,
    PresentationServiceProvider::class,
    PasswordRulesServiceProvider::class,
];
