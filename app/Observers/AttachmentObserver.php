<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Attachment;
use Illuminate\Support\Facades\Storage;

class AttachmentObserver
{
    /**
     * The physical file must never outlive its database row.
     *
     * A soft delete is not that moment: deleting a comment takes its files out of the bin, and the row can still be
     * restored, so the bytes stay until the row is force deleted.
     */
    public function deleted(Attachment $attachment): void
    {
        if (! $attachment->isForceDeleting()) {
            return;
        }

        Storage::disk($attachment->disk)->delete($attachment->path);
    }
}
