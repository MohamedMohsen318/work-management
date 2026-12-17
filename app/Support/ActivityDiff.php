<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/** The attribute diff an observer writes for a column that has no semantic action of its own (paper 5.5). */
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
