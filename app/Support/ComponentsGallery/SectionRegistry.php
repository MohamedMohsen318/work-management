<?php

declare(strict_types=1);

namespace App\Support\ComponentsGallery;

use App\Support\ComponentsGallery\Sections\ActivityFeedSection;
use App\Support\ComponentsGallery\Sections\AvatarSection;
use App\Support\ComponentsGallery\Sections\AvatarsSection;
use App\Support\ComponentsGallery\Sections\BadgeSection;
use App\Support\ComponentsGallery\Sections\EmptyStateRowSection;
use App\Support\ComponentsGallery\Sections\EmptyStateSection;
use App\Support\ComponentsGallery\Sections\FieldSection;
use App\Support\ComponentsGallery\Sections\FilterSelectSection;
use App\Support\ComponentsGallery\Sections\FlashSection;
use App\Support\ComponentsGallery\Sections\ModalSection;
use App\Support\ComponentsGallery\Sections\MultiSelectSection;
use App\Support\ComponentsGallery\Sections\PageHeaderSection;
use App\Support\ComponentsGallery\Sections\ProgressSection;
use App\Support\ComponentsGallery\Sections\RichEditorSection;
use App\Support\ComponentsGallery\Sections\RichStylesSection;
use App\Support\ComponentsGallery\Sections\RichTextSection;
use App\Support\ComponentsGallery\Sections\SharedHealthCardSection;
use App\Support\ComponentsGallery\Sections\StatCardSection;
use App\Support\ComponentsGallery\Sections\TasksBacklogCardSection;
use App\Support\ComponentsGallery\Sections\TasksHealthCardSection;
use App\Support\ComponentsGallery\Sections\TicketsCountdownSection;
use App\Support\ComponentsGallery\Sections\TicketsHealthCardSection;
use App\Support\ComponentsGallery\Sections\TicketsOpenCardSection;
use App\Support\ComponentsGallery\Sections\UserChipSection;
use Illuminate\Support\Facades\Lang;

/**
 * The page order and the one list of what the gallery shows: component key => the class that declares its section.
 * A key is the tag name without the x- prefix. Adding a component means adding one class and one line here.
 */
final class SectionRegistry
{
    /** @var array<string, class-string<SectionDefinition>> */
    private const SECTIONS = [
        'badge' => BadgeSection::class,
        'field' => FieldSection::class,
        'filter-select' => FilterSelectSection::class,
        'multi-select' => MultiSelectSection::class,
        'modal' => ModalSection::class,
        'flash' => FlashSection::class,
        'stat-card' => StatCardSection::class,
        'progress' => ProgressSection::class,
        'avatar' => AvatarSection::class,
        'avatars' => AvatarsSection::class,
        'user-chip' => UserChipSection::class,
        'rich-text' => RichTextSection::class,
        'rich-editor' => RichEditorSection::class,
        'activity-feed' => ActivityFeedSection::class,
        'empty-state' => EmptyStateSection::class,
        'empty-state.row' => EmptyStateRowSection::class,
        'page-header' => PageHeaderSection::class,
        'rich-styles' => RichStylesSection::class,
        'health-card' => SharedHealthCardSection::class,
        'tasks.backlog-card' => TasksBacklogCardSection::class,
        'tasks.health-card' => TasksHealthCardSection::class,
        'tickets.countdown' => TicketsCountdownSection::class,
        'tickets.health-card' => TicketsHealthCardSection::class,
        'tickets.open-card' => TicketsOpenCardSection::class,
    ];

    /** @return list<string> the component keys in page order */
    public static function keys(): array
    {
        return array_keys(self::SECTIONS);
    }

    /** @return array<string, class-string<SectionDefinition>> */
    public static function classes(): array
    {
        return self::SECTIONS;
    }

    /**
     * The section of one component with its demos not rendered yet.
     *
     * @throws \InvalidArgumentException for a key that is not registered
     */
    public static function section(string $key, GalleryContext $context): Section
    {
        $class = self::SECTIONS[$key] ?? throw new \InvalidArgumentException('No gallery section is registered for "'.$key.'".');
        $definition = new $class;
        $base = 'components_gallery.sections.'.$key;

        return new Section(
            key: $key,
            title: __($base.'.title'),
            summary: __($base.'.summary'),
            props: array_values((array) Lang::get($base.'.props')),
            usage: $definition->usage(),
            empty: $definition->empty(),
            data: $definition->data($context),
        );
    }
}
