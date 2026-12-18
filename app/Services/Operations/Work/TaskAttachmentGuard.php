<?php

declare(strict_types=1);

namespace App\Services\Operations\Work;

use App\Services\Rules\TaskAttachmentLimitException;
use App\Models\Task;
use Illuminate\Http\UploadedFile;

/**
 * Attachment limits of a TASK: at most MAX_FILES files and MAX_TOTAL_BYTES in total (existing + new).
 * The per-file limit (50 MB) stays in the form requests. Tickets have the same rule in TicketAttachmentGuard.
 * Called by AttachmentService::storeMany before anything is written to disk, so a refused upload leaves no files behind.
 */
class TaskAttachmentGuard
{
    public const MAX_FILES = 10;

    public const MAX_TOTAL_MB = 50;

    public const MAX_TOTAL_BYTES = self::MAX_TOTAL_MB * 1024 * 1024;

    /** @param  iterable<UploadedFile>  $files */
    public function assertWithin(Task $task, iterable $files): void
    {
        $count = 0;
        $bytes = 0;

        foreach ($files as $file) {
            $count++;
            $bytes += (int) $file->getSize();
        }

        if ($count === 0) {
            return;
        }

        // Files on the task itself and on its comments: one budget, whichever thread the upload came from.
        $usage = $task->exists ? $task->attachmentUsage() : ['count' => 0, 'bytes' => 0];
        $existing = $usage['count'];
        $used = $usage['bytes'];

        if ($existing + $count > self::MAX_FILES) {
            throw TaskAttachmentLimitException::tooMany($task->reference, self::MAX_FILES, $existing);
        }

        if ($used + $bytes > self::MAX_TOTAL_BYTES) {
            throw TaskAttachmentLimitException::tooBig($task->reference, self::MAX_TOTAL_MB, $used / 1048576);
        }
    }
}
