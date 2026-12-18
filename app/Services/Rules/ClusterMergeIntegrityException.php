<?php

declare(strict_types=1);

namespace App\Services\Rules;

/**
 * One of the six integrity assertions of a company merge failed, or a counter was about to go below zero. It names the
 * assertion and the first offending ids, and the merge's transaction rolls back: a merge either lands whole or does
 * not land at all.
 */
final class ClusterMergeIntegrityException extends BusinessRuleException
{
    /** @param list<int> $ids */
    public function __construct(public readonly string $assertion, public readonly array $ids = [])
    {
        parent::__construct(__('exceptions.cluster_merge_integrity', [
            'assertion' => $assertion,
            'ids' => implode(', ', array_map(static fn (int $id): string => (string) $id, $ids)),
        ]));
    }

    public function context(): array
    {
        return ['assertion' => $this->assertion, 'ids' => $this->ids];
    }

    public static function counterBelowZero(int $clusterId): self
    {
        return new self('occurrences_below_zero', [$clusterId]);
    }
}
