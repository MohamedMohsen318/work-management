<?php

declare(strict_types=1);

namespace App\Services\Rules;

final class LastAdminException extends BusinessRuleException
{
    public function __construct()
    {
        parent::__construct(__('exceptions.last_admin'));
    }
}
