<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery;

use App\Services\Activity\Timeline;
use Illuminate\Http\Request;

final readonly class GalleryContext
{
    public function __construct(
        public string $action,
        public ?string $priority,
        public ?string $status,
        public bool $reopen,
        public string $reopenUrl,
        public Timeline $timeline,
    ) {}

    public static function fromRequest(Request $request, Timeline $timeline): self
    {
        return new self(
            action: url()->current().'#c-filter-select',
            priority: self::queryString($request, 'demo_priority'),
            status: self::queryString($request, 'demo_status'),
            reopen: $request->query('modal') === 'reopen',
            reopenUrl: url()->current().'?modal=reopen#c-modal',
            timeline: $timeline,
        );
    }

    private static function queryString(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
