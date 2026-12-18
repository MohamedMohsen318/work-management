<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;

final class FlashSection extends AbstractSection
{
    public function key(): string
    {
        return 'flash';
    }

    public function usage(): string
    {
        return $this->tokens(<<<'BLADE'
            return back()->with('success', 'Saved');   // success | status | error

            <x-flash />
            BLADE);
    }

    public function empty(): Demo
    {
        return $this->demo('flash.empty', '<x-flash />');
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        $msg = static fn (string $key): string => __('components_gallery.sample.'.$key);

        return [
            $this->demo('flash.success', '<x-flash />', [], ['session' => ['success' => $msg('flash_saved')], 'prelude' => "->with('success', ...)"]),
            $this->demo('flash.status', '<x-flash />', [], ['session' => ['status' => $msg('flash_info')], 'prelude' => "->with('status', ...)"]),
            $this->demo('flash.error', '<x-flash />', [], ['session' => ['error' => $msg('flash_failed')], 'prelude' => "->with('error', ...)"]),
            $this->demo('flash.all', '<x-flash />', [], ['session' => ['success' => $msg('flash_saved'), 'status' => $msg('flash_info'), 'error' => $msg('flash_failed')]]),
            $this->demo('flash.long', '<x-flash />', [], ['session' => ['error' => $msg('flash_long')]]),
            $this->demo('flash.mixed_direction', '<x-flash />', [], ['session' => ['success' => $msg('flash_ar'), 'error' => $msg('flash_en')]]),
        ];
    }
}
