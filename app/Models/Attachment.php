<?php

declare(strict_types=1);

namespace App\Models;

use App\Observers\AttachmentObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Number;

#[ObservedBy([AttachmentObserver::class])]
class Attachment extends Model
{
    /** @var list<string> */
    protected $fillable = ['attachable_type', 'attachable_id', 'user_id', 'disk', 'path', 'original_name', 'mime_type', 'size'];

    /** @return MorphTo<Model, $this> */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function humanSize(): string
    {
        return (string) Number::fileSize((int) $this->size, 1);
    }

    public function extension(): string
    {
        return strtoupper(pathinfo($this->original_name, PATHINFO_EXTENSION));
    }
}
