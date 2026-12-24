<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TicketCounter extends Model
{
    protected $fillable = ['next_number'];

    protected function casts(): array
    {
        return [
            'next_number' => 'integer',
        ];
    }
}
