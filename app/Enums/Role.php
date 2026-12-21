<?php

namespace App\Enums;

enum Role: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Member = 'member';

    public function label(): string
    {
        return __('roles.'.$this->value);
    }
}
