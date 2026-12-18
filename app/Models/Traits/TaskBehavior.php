<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Models\Attachment;
use App\Models\Task;
use App\Models\TaskComment;
use App\Services\Activity\Timeline;
use App\Services\Activity\TimelineEntry;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

trait TaskBehavior
{
    public static function dueDay(?CarbonInterface $moment = null): string
    {
        return ($moment ?? now())->toDateString();
    }

    /** @return array{count: int, bytes: int} the files on the task and on its comments: one budget */
    public function attachmentUsage(): array
    {
        $rows = Attachment::query()->where(function ($query): void {
            $query->where('task_id', $this->getKey())->orWhereIn('task_comment_id', TaskComment::query()->where('task_id', $this->getKey())->select('id'));
        })->toBase()->selectRaw('count(*) as files, coalesce(sum(size), 0) as bytes')->first();

        return ['count' => (int) ($rows->files ?? 0), 'bytes' => (int) ($rows->bytes ?? 0)];
    }

    /**
     * The timeline: activity rows and comments merged at read time, newest first.
     *
     * @return Collection<int, TimelineEntry>
     */
    public function timeline(int $limit = 15): Collection
    {
        return app(Timeline::class)->forTask($this, $limit);
    }
}
