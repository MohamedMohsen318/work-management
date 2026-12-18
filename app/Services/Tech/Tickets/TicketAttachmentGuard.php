<?php

declare(strict_types=1);

namespace App\Services\Tech\Tickets;

use App\Services\Rules\TicketAttachmentLimitException;
use App\Models\Ticket;
use Illuminate\Http\UploadedFile;

/**
 * Attachment limits of a TICKET: at most MAX_FILES files and MAX_TOTAL_BYTES in total (existing + new), which also
 * caps the size of one request. The per-file limit (50 MB) stays in the form requests. Same shape as TaskAttachmentGuard.
 * Meant to be called by AttachmentService::storeMany before anything is written to disk (that one hook is requested in
 * the attachment gate in docs/architecture.md: AttachmentService is not a tickets file), so a refused upload leaves no files behind.
 */
class TicketAttachmentGuard
{
    public const MAX_FILES = 10;

    public const MAX_TOTAL_MB = 50;

    public const MAX_TOTAL_BYTES = self::MAX_TOTAL_MB * 1024 * 1024;

    /** @param  iterable<UploadedFile>  $files */
    public function assertWithin(Ticket $ticket, iterable $files): void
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

        // Files on the ticket itself and on its comments: one budget, whichever thread the upload came from.
        $usage = $ticket->exists ? $ticket->attachmentUsage() : ['count' => 0, 'bytes' => 0];
        $existing = $usage['count'];
        $used = $usage['bytes'];

        if ($existing + $count > self::MAX_FILES) {
            throw TicketAttachmentLimitException::tooMany($ticket->reference, self::MAX_FILES, $existing);
        }

        if ($used + $bytes > self::MAX_TOTAL_BYTES) {
            throw TicketAttachmentLimitException::tooBig($ticket->reference, self::MAX_TOTAL_MB, $used / 1048576);
        }
    }
}
