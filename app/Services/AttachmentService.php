<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\ActivityRecorder;
use App\Exceptions\FileStorageException;
use App\Models\Attachment;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Support\SubjectAction;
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

    public function store(UploadedFile $file, Ticket|Task $attachable, User $actor): Attachment
    {
        $directory = Str::snake(class_basename($attachable)).'/'.$attachable->getKey();
        $extension = $file->getClientOriginalExtension();
        $name = Str::uuid()->toString().($extension !== '' ? '.'.strtolower($extension) : '');

        $path = $file->storeAs($directory, $name, ['disk' => self::DISK]);

        if ($path === false) {
            throw new FileStorageException($file->getClientOriginalName());
        }

        try {
            $attachment = $attachable->attachments()->create([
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

        $this->activity->record($attachable, SubjectAction::of($attachable, 'attachment_added'), $actor, [
            'attachment_id' => $attachment->id, 'name' => $attachment->original_name, 'size' => $attachment->size,
        ]);

        return $attachment;
    }

    /**
     * @param  iterable<UploadedFile>  $files
     * @return Collection<int, Attachment>
     */
    public function storeMany(iterable $files, Ticket|Task $attachable, User $actor): Collection
    {
        // read the iterable once: the guard and the loop below both need the files (a generator can only be read once)
        $files = is_array($files) ? $files : iterator_to_array($files, false);

        if ($attachable instanceof Task) {
            $this->taskGuard->assertWithin($attachable, $files); // 10 files / 50 MB per task
        } else {
            $this->ticketGuard->assertWithin($attachable, $files); // same rule per ticket
        }

        $stored = new Collection;

        foreach ($files as $file) {
            $stored->push($this->store($file, $attachable, $actor));
        }

        return $stored;
    }

    public function delete(Attachment $attachment, User $actor): void
    {
        $subject = $attachment->attachable;
        $name = $attachment->original_name;

        $attachment->delete(); // AttachmentObserver removes the physical file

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

    public function download(Attachment $attachment): StreamedResponse
    {
        $disk = Storage::disk($attachment->disk);

        abort_unless($disk->exists($attachment->path), 404);

        return $disk->download($attachment->path, $attachment->original_name);
    }
}
