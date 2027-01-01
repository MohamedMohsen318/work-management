<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TicketCounter extends Model
{
    protected $fillable = ['next_number'];

    public static function takeNumber(): int
    {
        $counter = static::query()->lockForUpdate()->findOrFail(1);
        $number = max($counter->next_number, (int) Ticket::query()->max('number') + 1);

        $counter->update(['next_number' => $number + 1]);

        return $number;
    }

    protected function casts(): array
    {
        return ['next_number' => 'integer'];
    }
}
