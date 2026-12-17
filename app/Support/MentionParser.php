<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The @mention token (paper 2.7.3), in one pure place: a handle is `@` followed by letters, digits, dot, underscore or
 * dash, not glued to a word or to another @. Lower-cased, trailing punctuation trimmed, de-duplicated.
 *
 * This class reads nothing and writes nothing, so the rule can be unit tested without a database. Who a handle resolves
 * to, and whether that person may see the item, is the comment service's question, not this one.
 */
final class MentionParser
{
    public const PATTERN = '/(?<![\w@])@([A-Za-z0-9][A-Za-z0-9._-]*)/';

    /** @return list<string> the handles in the text, lower-cased, in the order they first appear */
    public function handles(string $body): array
    {
        preg_match_all(self::PATTERN, $body, $matches);

        /** @var list<string> $handles */
        $handles = collect($matches[1])
            ->map(fn (string $handle): string => strtolower(rtrim($handle, '.-_')))
            ->filter(fn (string $handle): bool => $handle !== '')
            ->unique()
            ->values()
            ->all();

        return $handles;
    }

    /**
     * The people the text names: active accounts with that username, never the author.
     *
     * @return Collection<int, User>
     */
    public function users(string $body, User $author): Collection
    {
        $handles = $this->handles($body);

        if ($handles === []) {
            return new Collection;
        }

        return User::query()->active()
            ->whereIn('username', $handles)
            ->whereKeyNot($author->getKey())
            ->orderBy('id')
            ->get()
            ->values();
    }
}
