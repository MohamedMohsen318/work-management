<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;

final class RichStylesSection extends AbstractSection
{
    private const BODY = '<h2>{t:rich_h2}</h2><p>{t:rich_p}</p><ul><li>{t:item_1}</li><li>{t:item_2}</li></ul><blockquote>{t:rich_quote}</blockquote><pre><code>{t:rich_code}</code></pre>';

    public function key(): string
    {
        return 'rich-styles';
    }

    public function usage(): string
    {
        return $this->tokens(<<<'BLADE'
            <x-rich-styles />
            <div class="rich-content"> ... </div>
            BLADE);
    }

    public function empty(): Demo
    {
        return $this->demo('rich-styles.empty', '<x-rich-styles /><div class="rich-content rounded border border-dashed p-2 text-sm"></div>');
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        return [
            $this->demo('rich-styles.content', '<x-rich-styles /><div class="rich-content text-sm">'.self::BODY.'</div>'),
            $this->demo('rich-styles.rtl', '<x-rich-styles /><div class="rich-content text-sm" dir="rtl">'.self::BODY.'</div>'),
            $this->demo('rich-styles.ltr', '<x-rich-styles /><div class="rich-content text-sm" dir="ltr">'.self::BODY.'</div>'),
        ];
    }
}
