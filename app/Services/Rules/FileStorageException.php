<?php

declare(strict_types=1);

namespace App\Services\Rules;

use Throwable;

final class FileStorageException extends BusinessRuleException
{
    public function __construct(public readonly string $filename, ?Throwable $previous = null)
    {
        parent::__construct(__('exceptions.file_storage', ['name' => $filename]), 0, $previous);
    }

    public function context(): array
    {
        return ['filename' => $this->filename];
    }
}
