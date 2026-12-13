<?php

declare(strict_types=1);

/** Attachment limits of a ticket (10 files, 50 MB in total). */
return [
    'too_many' => 'Ticket :reference can have at most :max attachments (it already has :existing).',
    'too_big' => 'The attachments of ticket :reference cannot exceed :max MB in total (:used MB are already used).',
];
