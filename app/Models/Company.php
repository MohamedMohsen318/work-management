<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CompanyStatus;
use App\Models\Relations\CompanyRelations;
use App\Models\Traits\CompanyBehavior;
use App\Models\Traits\CompanyScopes;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A customer, as a company. Soft deletes are part of the design: deleting a row turns its generated
 * active_key into NULL, which frees the name and the slug for the next live row without touching a single ticket.
 *
 * A ticket with no company is a general ticket (a bug or an outage that belongs to no customer), which is a real
 * state and not a gap: see Ticket::isGeneral().
 *
 * @property string $name
 * @property string $slug
 * @property string|null $contact_name
 * @property string|null $contact_email
 * @property string|null $contact_phone
 * @property string|null $notes
 * @property CompanyStatus $status
 */
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use CompanyBehavior, CompanyRelations, CompanyScopes, HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'contact_name',
        'contact_email',
        'contact_phone',
        'status',
        'notes',
    ];

    protected $casts = [
        'status' => CompanyStatus::class,
    ];
}
