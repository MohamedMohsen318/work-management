<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Attachment;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use App\Services\Activity\ActivityRecorder;
use App\Services\Activity\SubjectAction;
use App\Services\Operations\Work\TaskAttachmentGuard;
use App\Services\Rules\CommentAttachmentRefusedException;
use App\Services\Rules\FileStorageException;
use App\Services\Tech\Tickets\TicketAttachmentGuard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Private file storage for ticket / task attachments (disk: "attachments", never publicly served). */
class AttachmentService
{
    public const DISK = 'attachments';

    public function __construct(
        private readonly ActivityRecorder $activity,
        private readonly TaskAttachmentGuard $taskGuard,
        private readonly TicketAttachmentGuard $ticketGuard,
    ) {}

    public function store(UploadedFile $file, Ticket|Task|TicketComment|TaskComment $parent, User $actor): Attachment
    {
        $directory = Str::snake(class_basename($parent)).'/'.$parent->getKey();
        $extension = $file->getClientOriginalExtension();
        $name = Str::uuid()->toString().($extension !== '' ? '.'.strtolower($extension) : '');

        $path = $file->storeAs($directory, $name, ['disk' => self::DISK]);

        if ($path === false) {
            throw new FileStorageException($file->getClientOriginalName());
        }

        try {
            $attachment = $parent->attachments()->create([
                'user_id' => $actor->getKey(),
                'disk' => self::DISK,
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
                'size' => $file->getSize() ?: 0,
            ]);
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($path);

            throw $e;
        }

        $this->activity->record($this->subjectOf($parent), SubjectAction::of($this->subjectOf($parent), 'attachment_added'), $actor, [
            'attachment_id' => $attachment->id,
            'name' => $attachment->original_name,
            'size' => $attachment->size,
            'comment_id' => $parent instanceof TicketComment || $parent instanceof TaskComment ? $parent->getKey() : null,
        ]);

        return $attachment;
    }

    /**
     * @param  iterable<UploadedFile>  $files
     * @return Collection<int, Attachment>
     */
    public function storeMany(iterable $files, Ticket|Task|TicketComment|TaskComment $parent, User $actor): Collection
    {
        // read the iterable once: the guard and the loop below both need the files (a generator can only be read once)
        $files = is_array($files) ? $files : iterator_to_array($files, false);

        if ($parent instanceof TicketComment && $parent->isCustomerVisible()) {
            throw CommentAttachmentRefusedException::customerVisible(
                array_map(fn (UploadedFile $file): string => $file->getClientOriginalName(), $files),
            );
        }

        $subject = $this->subjectOf($parent);

        if ($subject instanceof Task) {
            $this->taskGuard->assertWithin($subject, $files); // 10 files / 50 MB per task
        } else {
            $this->ticketGuard->assertWithin($subject, $files); // same rule per ticket, comment files included
        }

        $stored = new Collection;

        foreach ($files as $file) {
            $stored->push($this->store($file, $parent, $actor));
        }

        return $stored;
    }

    /** The ticket or task a file hangs on, following a comment to its item. */
    private function subjectOf(Ticket|Task|TicketComment|TaskComment $parent): Ticket|Task
    {
        return match (true) {
            $parent instanceof TicketComment => $parent->ticket,
            $parent instanceof TaskComment => $parent->task,
            default => $parent,
        };
    }

    public function delete(Attachment $attachment, User $actor): void
    {
        $subject = $attachment->subject();
        $name = $attachment->original_name;

        $attachment->forceDelete(); // AttachmentObserver removes the physical file

        if ($subject !== null) {
            $this->activity->record($subject, SubjectAction::of($subject, 'attachment_removed'), $actor, ['name' => $name]);
        }
    }

    /**
     * Remove orphan files after a database rollback.
     *
     * @param  iterable<string>  $paths
     */
    public function purgePaths(iterable $paths): void
    {
        foreach ($paths as $path) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    /**
     * The bytes, as a download. Three headers, and each one closes a hole: the browser is told to save
     * rather than render, the type is the one that was stored and never the one a request claimed, and nosniff stops
     * the browser from second-guessing that type.
     */
    public function download(Attachment $attachment): StreamedResponse
    {
        $disk = Storage::disk($attachment->disk);

        abort_unless($disk->exists($attachment->path), 404);

        return $disk->download($attachment->path, $this->downloadName($attachment->original_name), [
            'Content-Type' => $attachment->mime_type !== null && $attachment->mime_type !== ''
                ? $attachment->mime_type
                : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** The stored original name, with anything that could steer a path or a header taken out of it. */
    private function downloadName(string $original): string
    {
        $name = basename(str_replace('\\', '/', $original));
        $name = (string) preg_replace('/[\x00-\x1f\x7f"\r\n]/', '', $name);
        $name = trim($name);

        return $name === '' || $name === '.' || $name === '..' ? 'attachment' : $name;
    }
}
