<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Attachment;
use Illuminate\Support\Facades\Storage;

class AttachmentObserver
{
    public function deleted(Attachment $attachment): void
    {
        if (! $attachment->isForceDeleting()) {
            return;
        }

        Storage::disk($attachment->disk)->delete($attachment->path);
    }
}
