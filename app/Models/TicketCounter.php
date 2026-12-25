<?php

namespace App\Models;

use App\Traits\AdvancesTicketNumbersTrait;
use Illuminate\Database\Eloquent\Model;

class TicketCounter extends Model
{
    use AdvancesTicketNumbersTrait;

    protected $fillable = ['next_number'];

    protected function casts(): array
    {
        return [
            'next_number' => 'integer',
        ];
    }
}
