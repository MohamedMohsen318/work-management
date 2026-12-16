<?php

declare(strict_types=1);

namespace Tests\Concerns;

/**
 * bootstrap/app.php registers the task routes, so there is nothing to load. The empty method stays only because
 * some tests still call it.
 */
trait LoadsTaskAreaRoutes
{
    protected function loadTaskAreaRoutes(): void {}
}
