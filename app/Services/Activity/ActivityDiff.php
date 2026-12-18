<?php

declare(strict_types=1);

namespace App\Services\Activity;

use Illuminate\Database\Eloquent\Model;

final class ActivityDiff
{
    /**
     * @param  list<string>  $attributes
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public static function changes(Model $model, array $attributes): array
    {
        $changes = [];

        foreach ($attributes as $attribute) {
            if ($model->wasChanged($attribute)) {
                $changes[$attribute] = [
                    'old' => self::scalar($model->getOriginal($attribute)),
                    'new' => self::scalar($model->getAttribute($attribute)),
                ];
            }
        }

        return $changes;
    }

    private static function scalar(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i'),
            default => $value,
        };
    }
}
