<?php

declare(strict_types=1);

/** Why a comment refuses a file (paper 2.7.2). */
return [
    'customer_comment' => 'A customer update cannot hold files (:files). Send the note internally, or remove the files first.',
    'holds_files' => 'This comment still holds files (:files). Remove them before moving it to the customer thread.',
];
