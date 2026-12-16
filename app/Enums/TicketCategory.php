<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** What a ticket is about. Stored in tickets.category; it used to be a row in the categories table. */
enum TicketCategory: string
{
    use HasOptions;

    case Incident = 'incident';
    case Integration = 'integration';
    case Enhancement = 'enhancement';
    case ServiceRequest = 'service_request';
    case Bug = 'bug';
    case ChangeRequest = 'change_request';
    case Support = 'support';
    case FeatureRequest = 'feature_request';
    case AccessPermissions = 'access_permissions';
    case Reporting = 'reporting';
    case DataQuality = 'data_quality';
    case Configuration = 'configuration';

    public static function langKey(): string
    {
        return 'ticket_category';
    }
}
