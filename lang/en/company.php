<?php

declare(strict_types=1);

// The companies screen and the company field of the ticket form (phase 1 of the target architecture).

return [
    'title' => 'Companies',
    'nav' => 'Companies',
    'index_subtitle' => 'The customers a ticket can belong to. A ticket with no company is a general ticket.',
    'create' => 'New company',
    'create_subtitle' => 'A company is the customer side of a ticket: a name, a contact and a status.',
    'edit' => 'Edit company',
    'edit_subtitle' => 'Details, status, tickets and merges of this company.',
    'search' => 'Search name, contact or e-mail',
    'field_label' => 'Company',
    'field_hint' => 'Leave it empty for a general ticket: a bug or an outage that belongs to no customer.',
    'general' => 'General / system',
    'reporter' => 'Reported by',
    'reporter_hint' => 'Who reported a general ticket. Internal: it never reaches the share page.',
    'filter' => 'Company',
    'fields' => [
        'name' => 'Name',
        'name_hint' => 'The customer as a company, e.g. Acme Co.',
        'slug' => 'Slug',
        'slug_hint' => 'Used in links and exports. Leave it empty to derive it from the name.',
        'contact_name' => 'Contact person',
        'contact_email' => 'Contact e-mail',
        'contact_phone' => 'Contact phone',
        'status' => 'Status',
        'notes' => 'Notes',
        'merge_into' => 'Merge into',
    ],
    'columns' => [
        'tickets' => 'Tickets',
    ],
    'sections' => [
        'details' => 'Company details',
        'tickets' => 'Tickets of this company',
        'tickets_hint' => ':count ticket(s) in total, the newest 20 are listed.',
        'status' => 'Status',
        'status_hint' => 'Ended means the partnership is over; the tickets keep their company.',
        'merge' => 'Merge into another company',
        'merge_hint' => 'The tickets move to the company you pick, the contact details fill the gaps there, and this company is deleted.',
        'merge_confirm' => 'Merge this company into the one you picked? This cannot be undone from the screen.',
        'merge_action' => 'Merge',
        'delete' => 'Delete',
        'delete_hint' => 'Only a company whose tickets are all archived can be deleted.',
        'delete_confirm' => 'Delete this company? Its archived tickets keep pointing at it.',
        'delete_action' => 'Delete company',
        'merges' => 'Merge history',
        'merged_line' => ':from was merged into :into on :when, :count ticket(s) moved.',
        'no_merges' => 'This company has never been merged.',
    ],
    'flash' => [
        'created' => 'The company :name was created.',
        'status_saved' => 'The company status was saved.',
        'deleted' => 'The company :name was deleted.',
        'merged' => ':from was merged into :into.',
    ],
];
