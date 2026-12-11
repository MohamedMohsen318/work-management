<?php

declare(strict_types=1);

/** Attachment limits of a task (10 files, 50 MB in total). */
return [
    'too_many' => 'Task :reference can have at most :max attachments (it already has :existing).',
    'too_big' => 'The attachments of task :reference cannot exceed :max MB in total (:used MB are already used).',
];
