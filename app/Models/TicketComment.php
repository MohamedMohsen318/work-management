<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CommentVisibility;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A comment on a ticket (paper 2.7.1). Two threads share this table: internal notes staff write for each other, and
 * customer updates that are stored and shown to staff in their own thread. The visibility column is the whole
 * difference, and it is an enum, not a free string.
 *
 * The author is SET NULL on delete, so a deleted account never erases what it wrote.
 */
class TicketComment extends Model
{
    use HasFactory, SoftDeletes;

    /** @var list<string> */
    protected $fillable = ['ticket_id', 'author_id', 'body', 'visibility', 'edited_at', 'deleted_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'visibility' => CommentVisibility::class,
            'edited_at' => 'datetime',
            'created_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by')->withTrashed();
    }

    /** @return HasMany<CommentMention, $this> */
    public function mentions(): HasMany
    {
        return $this->hasMany(CommentMention::class);
    }

    /** @return HasMany<Attachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /** The item this comment belongs to, so a service that serves both subjects can name it once. */
    public function subject(): Ticket
    {
        return $this->ticket;
    }

    public function isCustomerVisible(): bool
    {
        return $this->visibility->isCustomer();
    }
}
