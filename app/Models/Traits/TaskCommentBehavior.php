<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Models\Task;

trait TaskCommentBehavior
{
    public function subject(): Task
    {
        return $this->task;
    }
}
