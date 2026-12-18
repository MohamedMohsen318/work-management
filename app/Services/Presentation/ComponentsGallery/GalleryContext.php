<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery;

use Illuminate\Http\Request;

/** Everything the demos need from the request, read once: the filter choices and the re-opened dialog. */
final readonly class GalleryContext
{
    public function __construct(
        public string $action,
        public ?string $priority,
        public ?string $status,
        public bool $reopen,
        public string $reopenUrl,
    ) {}

    public static function fromRequest(Request $request): self
    {
        return new self(
            action: url()->current().'#c-filter-select',
            priority: self::queryString($request, 'demo_priority'),
            status: self::queryString($request, 'demo_status'),
            reopen: $request->query('modal') === 'reopen',
            reopenUrl: url()->current().'?modal=reopen#c-modal',
        );
    }

    private static function queryString(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
