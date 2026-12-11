<?php

declare(strict_types=1);

namespace App\Support\ComponentsGallery;

use App\Enums\Priority;
use App\Enums\ResolutionResult;
use App\Enums\SprintStatus;
use App\Enums\TaskStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use Illuminate\Support\Facades\Lang;

/**
 * What the gallery shows: for each shared component a usage snippet, its empty state and demos with real data.
 *
 * A demo is a Blade string plus the variables it needs. Short {t:name} tokens inside a string are replaced by the
 * matching line of lang/*\/components_gallery.php (sample.*), so no visible text lives in this file.
 * Sample texts used as tokens must not contain  < > " ' & @ { }  (a test checks that).
 */
final class Catalog
{
    /** The order of the page. */
    public const KEYS = [
        'badge', 'field', 'filter-select', 'multi-select', 'modal', 'flash', 'stat-card', 'progress',
        'avatars', 'user-chip', 'rich-text', 'rich-editor', 'activity-feed', 'empty-state', 'page-header', 'rich-styles',
    ];

    /**
     * @param  array<string, mixed>  $ctx  see Gallery::context()
     * @return array{usage: string, empty: array<string, mixed>, data: list<array<string, mixed>>}
     */
    public static function section(string $key, array $ctx): array
    {
        return match ($key) {
            'badge' => self::badge(),
            'field' => self::field(),
            'filter-select' => self::filterSelect($ctx),
            'multi-select' => self::multiSelect(),
            'modal' => self::modal($ctx),
            'flash' => self::flash(),
            'stat-card' => self::statCard(),
            'progress' => self::progress(),
            'avatars' => self::avatars(),
            'user-chip' => self::userChip(),
            'rich-text' => self::richText(),
            'rich-editor' => self::richEditor(),
            'activity-feed' => self::activityFeed(),
            'empty-state' => self::emptyState(),
            'page-header' => self::pageHeader(),
            'rich-styles' => self::richStyles(),
        };
    }

    // ---------------------------------------------------------------- badge

    private static function badge(): array
    {
        $row = '<div class="flex flex-wrap gap-2">';

        return [
            'usage' => self::tokens(<<<'BLADE'
                <x-badge :value="$ticket->status" />
                <x-badge :value="$ticket->priority" :icon="true" />
                <x-badge value="custom_key" class="ring-1 ring-brand-900" />
                BLADE),
            'empty' => self::demo('badge.empty', '<x-badge value="" />'),
            'data' => [
                self::demo('badge.ticket_status', $row.'@foreach ($cases as $case)<x-badge :value="$case" />@endforeach</div>', ['cases' => TicketStatus::cases()]),
                self::demo('badge.priority', $row.'@foreach ($cases as $case)<x-badge :value="$case" :icon="true" />@endforeach</div>', ['cases' => Priority::cases()]),
                self::demo('badge.task_status', $row.'@foreach ($cases as $case)<x-badge :value="$case" />@endforeach</div>', ['cases' => TaskStatus::cases()]),
                self::demo('badge.sprint_status', $row.'@foreach ($cases as $case)<x-badge :value="$case" />@endforeach</div>', ['cases' => SprintStatus::cases()]),
                self::demo('badge.role', $row.'@foreach ($cases as $case)<x-badge :value="$case" />@endforeach</div>', ['cases' => UserRole::cases()]),
                self::demo('badge.resolution', $row.'@foreach ($cases as $case)<x-badge :value="$case" />@endforeach</div>', ['cases' => ResolutionResult::cases()]),
                self::demo('badge.free_string', $row.'<x-badge value="custom_key" /><x-badge value="in_progress" /><x-badge value="blocked" class="ring-1 ring-brand-900" /></div>'),
            ],
        ];
    }

    // ---------------------------------------------------------------- field

    private static function field(): array
    {
        return [
            'usage' => self::tokens(<<<'BLADE'
                <x-field name="title" label="{t:field_title}" :required="true" hint="{t:field_hint}">
                    <input id="title" name="title" class="input" value="{{ old('title') }}">
                </x-field>
                BLADE),
            'empty' => self::demo('field.empty', '<x-field name="demo_empty"><input id="demo_empty" name="demo_empty" class="input"></x-field>'),
            'data' => [
                self::demo('field.basic', '<x-field name="demo_basic" label="{t:field_title}"><input id="demo_basic" name="demo_basic" class="input" value="{t:field_value}"></x-field>'),
                self::demo('field.required_hint', '<x-field name="demo_required" label="{t:field_title}" :required="true" hint="{t:field_hint}"><input id="demo_required" name="demo_required" class="input"></x-field>'),
                self::demo('field.error', '<x-field name="demo_email" label="{t:field_email}" :required="true"><input id="demo_email" name="demo_email" class="input input-error" value="{t:field_value}"></x-field>', [], ['errors' => ['demo_email' => __('components_gallery.sample.error_email')]]),
                self::demo('field.error_over_hint', '<x-field name="demo_both" label="{t:field_email}" hint="{t:field_hint}"><input id="demo_both" name="demo_both" class="input input-error"></x-field>', [], ['errors' => ['demo_both' => __('components_gallery.sample.error_email')]]),
                self::demo('field.controls', '<div class="grid gap-3 md:grid-cols-2"><x-field name="demo_notes" label="{t:field_notes}"><textarea id="demo_notes" name="demo_notes" rows="3" class="input"></textarea></x-field><x-field name="demo_select" label="{t:fs_priority}"><select id="demo_select" name="demo_select" class="input"><option>{t:fs_priority}</option></select></x-field></div>'),
            ],
        ];
    }

    // ---------------------------------------------------------------- filter-select

    private static function filterSelect(array $ctx): array
    {
        $form = '<form method="GET" action="{{ $action }}" class="flex flex-wrap items-center gap-2">';
        $vars = ['action' => $ctx['action'], 'priorities' => Priority::options(), 'statuses' => TicketStatus::options(), 'priority' => $ctx['priority'], 'status' => $ctx['status']];

        return [
            'usage' => self::tokens(<<<'BLADE'
                <form method="GET" action="{{ url()->current() }}">
                    <x-filter-select name="priority" label="{t:fs_priority}" :options="\App\Enums\Priority::options()" :value="request('priority')" />
                </form>
                BLADE),
            'empty' => self::demo('filter-select.empty', $form.'<x-filter-select name="demo_none" label="{t:fs_priority}" :options="[]" /></form>', $vars),
            'data' => [
                self::demo('filter-select.priority', $form.'<x-filter-select name="demo_priority" label="{t:fs_priority}" :options="$priorities" :value="$priority" /></form>', $vars),
                self::demo('filter-select.bar', $form.'<x-filter-select name="demo_status" label="{t:fs_status}" :options="$statuses" :value="$status" /><x-filter-select name="demo_priority" label="{t:fs_priority}" :options="$priorities" :value="$priority" /><a href="{{ $action }}" class="link text-sm">{t:clear}</a></form>', $vars),
                self::demo('filter-select.preselected', $form.'<x-filter-select name="demo_fixed" label="{t:fs_priority}" :options="$priorities" value="high" /></form>', $vars),
                self::demo('filter-select.long_labels', $form.'<x-filter-select name="demo_long" label="{t:fs_status}" :options="$statuses" value="waiting_for_customer_response" /></form>', $vars),
            ],
        ];
    }

    // ---------------------------------------------------------------- multi-select

    private static function multiSelect(): array
    {
        $vars = ['options' => Samples::userOptions()];

        return [
            'usage' => self::tokens(<<<'BLADE'
                <x-multi-select name="assignees" :options="$users->pluck('name', 'id')" :selected="old('assignees', [])" :invalid="$errors->has('assignees')" placeholder="{t:ms_placeholder}" />
                BLADE),
            'empty' => self::demo('multi-select.empty', '<x-multi-select name="demo_ms_empty" :options="[]" />'),
            'data' => [
                self::demo('multi-select.none', '<x-multi-select name="demo_ms_none" :options="$options" />', $vars),
                self::demo('multi-select.selected', '<x-multi-select name="demo_ms_two" :options="$options" :selected="[1, 3]" />', $vars),
                self::demo('multi-select.all', '<x-multi-select name="demo_ms_all" :options="$options" :selected="[1, 2, 3, 4, 5, 6]" />', $vars),
                self::demo('multi-select.invalid', '<x-multi-select name="demo_ms_bad" :options="$options" :invalid="true" />', $vars),
                self::demo('multi-select.placeholder', '<x-multi-select name="demo_ms_ph" :options="$options" placeholder="{t:ms_placeholder}" />', $vars),
            ],
        ];
    }

    // ---------------------------------------------------------------- modal

    private static function modal(array $ctx): array
    {
        $open = static fn (string $name): string => '<button type="button" class="btn-primary" @click="$dispatch(\'open-modal\', \''.$name.'\')">{t:modal_open}</button>';
        $buttons = '<div class="flex justify-end gap-2"><button type="button" class="btn-outline" @click="show = false">{t:cancel}</button><button type="button" class="btn-primary" @click="show = false">{t:save}</button></div>';
        $form = fn (string $f): string => '<form class="space-y-3" onsubmit="return false"><x-field name="'.$f.'" label="{t:field_title}" :required="true"><input id="'.$f.'" name="'.$f.'" class="input"></x-field>'.$buttons.'</form>';

        return [
            'usage' => self::tokens(<<<'BLADE'
                <button type="button" class="btn-primary" @click="$dispatch('open-modal', 'edit-title')">{t:modal_open}</button>

                <x-modal name="edit-title" title="{t:modal_title}" max-width="max-w-lg" :open="$errors->any()">
                    <form method="POST" action="{{ $url }}"> ... </form>
                </x-modal>
                BLADE),
            'empty' => self::demo('modal.empty', $open('gallery-modal-empty').'<x-modal name="gallery-modal-empty" title="{t:modal_title}"></x-modal>'),
            'data' => [
                self::demo('modal.form', $open('gallery-modal-form').'<x-modal name="gallery-modal-form" title="{t:modal_title}">'.$form('demo_modal_title').'</x-modal>'),
                self::demo('modal.wide', $open('gallery-modal-wide').'<x-modal name="gallery-modal-wide" title="{t:modal_title}" max-width="max-w-3xl"><p class="text-sm text-gray-600 mb-3">{t:modal_text}</p>'.$buttons.'</x-modal>'),
                self::demo('modal.error', $open('gallery-modal-error').'<x-modal name="gallery-modal-error" title="{t:modal_title}">'.$form('demo_modal_bad').'</x-modal>', [], ['errors' => ['demo_modal_bad' => __('components_gallery.sample.error_title')]]),
                self::demo('modal.long', $open('gallery-modal-long').'<x-modal name="gallery-modal-long" title="{t:modal_title}">@foreach (range(1, 12) as $i)<p class="text-sm text-gray-600 mb-3">{t:modal_text}</p>@endforeach'.$buttons.'</x-modal>'),
                self::demo('modal.reopen', '<a href="{{ $reopenUrl }}" class="btn-outline inline-flex">{t:modal_reopen}</a><x-modal name="gallery-modal-reopen" title="{t:modal_title}" :open="$reopen">'.$form('demo_modal_reopen').'</x-modal>', ['reopen' => $ctx['reopen'], 'reopenUrl' => $ctx['reopenUrl']]),
            ],
        ];
    }

    // ---------------------------------------------------------------- flash

    private static function flash(): array
    {
        $msg = fn (string $k): string => __('components_gallery.sample.'.$k);

        return [
            'usage' => self::tokens(<<<'BLADE'
                return back()->with('success', 'Saved');   // success | status | error

                <x-flash />
                BLADE),
            'empty' => self::demo('flash.empty', '<x-flash />'),
            'data' => [
                self::demo('flash.success', '<x-flash />', [], ['session' => ['success' => $msg('flash_saved')], 'prelude' => "->with('success', ...)"]),
                self::demo('flash.status', '<x-flash />', [], ['session' => ['status' => $msg('flash_info')], 'prelude' => "->with('status', ...)"]),
                self::demo('flash.error', '<x-flash />', [], ['session' => ['error' => $msg('flash_failed')], 'prelude' => "->with('error', ...)"]),
                self::demo('flash.all', '<x-flash />', [], ['session' => ['success' => $msg('flash_saved'), 'status' => $msg('flash_info'), 'error' => $msg('flash_failed')]]),
                self::demo('flash.long', '<x-flash />', [], ['session' => ['error' => $msg('flash_long')]]),
                self::demo('flash.mixed_direction', '<x-flash />', [], ['session' => ['success' => $msg('flash_ar'), 'error' => $msg('flash_en')]]),
            ],
        ];
    }

    // ---------------------------------------------------------------- stat-card

    private static function statCard(): array
    {
        $grid = '<div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">';

        return [
            'usage' => self::tokens(<<<'BLADE'
                <x-stat-card label="{t:stat_open}" :value="$open" icon="ticket" :delta="\App\Support\Percent::change($open, $last)" :lower-is-better="true" hint="{t:stat_hint}" tone="warn" />
                BLADE),
            'empty' => self::demo('stat-card.empty', '<div class="max-w-xs"><x-stat-card label="{t:stat_open}" :value="0" icon="ticket" /></div>'),
            'data' => [
                self::demo('stat-card.delta', $grid.'<x-stat-card label="{t:stat_resolved}" :value="42" icon="check-circle" :delta="\App\Support\Percent::change(42, 36)" /><x-stat-card label="{t:stat_resolved}" :value="30" icon="check-circle" :delta="\App\Support\Percent::change(30, 36)" /><x-stat-card label="{t:stat_overdue}" :value="3" icon="clock" :delta="\App\Support\Percent::change(3, 5)" :lower-is-better="true" /><x-stat-card label="{t:stat_overdue}" :value="7" icon="clock" :delta="\App\Support\Percent::change(7, 5)" :lower-is-better="true" /></div>'),
                self::demo('stat-card.tones', $grid.'<x-stat-card label="{t:stat_open}" :value="18" icon="ticket" /><x-stat-card label="{t:stat_overdue}" :value="3" icon="alert-triangle" tone="danger" /><x-stat-card label="{t:stat_open}" :value="9" icon="flame" tone="warn" /><x-stat-card label="{t:stat_resolved}" :value="42" icon="target" tone="good" hint="{t:stat_hint}" /></div>'),
                self::demo('stat-card.slot', '<div class="max-w-xs"><x-stat-card label="{t:stat_sla}" :value="\App\Support\Percent::of(18, 24).\'%\'" icon="gauge" size="text-2xl"><div class="mt-2"><x-progress :value="\App\Support\Percent::of(18, 24)" w="w-32" /></div></x-stat-card></div>'),
                self::demo('stat-card.long', '<div class="max-w-xs"><x-stat-card label="{t:stat_long_label}" :value="number_format(1234567)" icon="users" hint="{t:stat_hint}" /></div>'),
            ],
        ];
    }

    // ---------------------------------------------------------------- progress

    private static function progress(): array
    {
        $rows = static fn (array $items): string => '<div class="space-y-2">'.implode('', array_map(static fn (string $i): string => '<div>'.$i.'</div>', $items)).'</div>';

        return [
            'usage' => self::tokens(<<<'BLADE'
                <x-progress :value="$task->progress" />
                <x-progress :value="60" :label="false" w="w-48" tone="bg-amber-500" />
                BLADE),
            'empty' => self::demo('progress.empty', '<x-progress />'),
            'data' => [
                self::demo('progress.values', $rows(['<x-progress :value="0" />', '<x-progress :value="35" />', '<x-progress :value="100" />', '<x-progress :value="\App\Support\Percent::of(1, 3)" />'])),
                self::demo('progress.tones', $rows(['<x-progress :value="70" w="w-48" />', '<x-progress :value="55" w="w-48" tone="bg-amber-500" />', '<x-progress :value="30" w="w-48" tone="bg-red-500" />', '<x-progress :value="45" w="w-48" tone="bg-blue-500" />'])),
                self::demo('progress.no_label', $rows(['<x-progress :value="60" :label="false" w="w-48" />'])),
                self::demo('progress.out_of_range', $rows(['<x-progress :value="150" />', '<x-progress :value="-10" />'])),
            ],
        ];
    }

    // ---------------------------------------------------------------- avatars

    private static function avatars(): array
    {
        $vars = ['users' => Samples::users(), 'edge' => Samples::edgeUsers()];

        return [
            'usage' => self::tokens(<<<'BLADE'
                <x-avatars :users="$ticket->assignees" />
                <x-avatars :users="$ticket->assignees" :max="5" />
                BLADE),
            'empty' => self::demo('avatars.empty', '<x-avatars :users="[]" />'),
            'data' => [
                self::demo('avatars.one', '<x-avatars :users="$users->take(1)" />', $vars),
                self::demo('avatars.three', '<x-avatars :users="$users->take(3)" />', $vars),
                self::demo('avatars.overflow', '<x-avatars :users="$users" />', $vars),
                self::demo('avatars.max', '<x-avatars :users="$users" :max="5" />', $vars),
                self::demo('avatars.names', '<x-avatars :users="$edge" :max="4" />', $vars),
            ],
        ];
    }

    // ---------------------------------------------------------------- user-chip

    private static function userChip(): array
    {
        $vars = ['users' => Samples::users(), 'edge' => Samples::edgeUsers()];

        return [
            'usage' => self::tokens(<<<'BLADE'
                <x-user-chip :user="$ticket->creator" />
                BLADE),
            'empty' => self::demo('user-chip.empty', '<x-user-chip :user="null" />'),
            'data' => [
                self::demo('user-chip.user', '<x-user-chip :user="$users[0]" />', $vars),
                self::demo('user-chip.names', '<div class="space-y-2">@foreach ($edge as $u)<div><x-user-chip :user="$u" /></div>@endforeach</div>', $vars),
                self::demo('user-chip.table', '<div class="tbl-wrap"><table class="tbl"><thead><tr><th>{t:th_name}</th><th>{t:th_status}</th></tr></thead><tbody>@foreach ($users->take(3) as $u)<tr><td><x-user-chip :user="$u" /></td><td><x-badge value="open" /></td></tr>@endforeach<tr><td><x-user-chip :user="null" /></td><td><x-badge value="blocked" /></td></tr></tbody></table></div>', $vars),
            ],
        ];
    }

    // ---------------------------------------------------------------- rich-text

    private static function richText(): array
    {
        $html = __('components_gallery.data.rich_html');
        $hostile = __('components_gallery.data.rich_hostile');
        $demo = static fn (string $id, string $code, array $vars, ?string $input = null): array => self::demo($id, $code, $vars, ['input' => $input]);

        return [
            'usage' => self::tokens(<<<'BLADE'
                <x-rich-text :value="$ticket->description" class="text-sm" />
                <x-rich-text :value="$ticket->description" empty="{t:rt_empty}" />
                BLADE),
            'empty' => self::demo('rich-text.empty', '<x-rich-text :value="null" />'),
            'data' => [
                $demo('rich-text.formatted', '<x-rich-text :value="$html" class="text-sm" />', ['html' => $html], $html),
                $demo('rich-text.arabic', '<x-rich-text :value="$html" class="text-sm" />', ['html' => __('components_gallery.data.rich_ar')], __('components_gallery.data.rich_ar')),
                $demo('rich-text.legacy_plain', '<x-rich-text :value="$text" class="text-sm" />', ['text' => __('components_gallery.data.rich_plain')], __('components_gallery.data.rich_plain')),
                $demo('rich-text.hostile', '<x-rich-text :value="$html" class="text-sm" />', ['html' => $hostile], $hostile),
                $demo('rich-text.custom_empty', '<x-rich-text :value="\'\'" empty="{t:rt_empty}" class="text-sm" />', []),
            ],
        ];
    }

    // ---------------------------------------------------------------- rich-editor

    private static function richEditor(): array
    {
        $html = __('components_gallery.data.rich_html');

        return [
            'usage' => self::tokens(<<<'BLADE'
                <x-rich-editor name="description" :value="old('description', $ticket->description)" :invalid="$errors->has('description')" :rows="8" label="{t:rich_label}" />
                BLADE),
            'empty' => self::demo('rich-editor.empty', '<x-rich-editor name="demo_editor_empty" />'),
            'data' => [
                self::demo('rich-editor.value', '<x-rich-editor name="demo_editor_value" :value="$html" />', ['html' => $html]),
                self::demo('rich-editor.arabic', '<x-rich-editor name="demo_editor_ar" :value="$html" />', ['html' => __('components_gallery.data.rich_ar')]),
                self::demo('rich-editor.legacy_plain', '<x-rich-editor name="demo_editor_plain" :value="$text" />', ['text' => __('components_gallery.data.rich_plain')]),
                self::demo('rich-editor.invalid', '<x-rich-editor name="demo_editor_invalid" :invalid="true" />'),
                self::demo('rich-editor.rows_label', '<x-rich-editor name="demo_editor_rows" :rows="3" label="{t:rich_label}" />'),
            ],
        ];
    }

    // ---------------------------------------------------------------- activity-feed

    private static function activityFeed(): array
    {
        return [
            'usage' => self::tokens(<<<'BLADE'
                <x-activity-feed :activities="$ticket->activities" />
                BLADE),
            'empty' => self::demo('activity-feed.empty', '<x-activity-feed :activities="[]" />'),
            'data' => [
                self::demo('activity-feed.mixed', '<x-activity-feed :activities="$logs" />', ['logs' => Samples::logs()]),
                self::demo('activity-feed.single', '<x-activity-feed :activities="$logs" />', ['logs' => Samples::oneLog()]),
                self::demo('activity-feed.texts', '<x-activity-feed :activities="$logs" />', ['logs' => Samples::textLogs()]),
            ],
        ];
    }

    // ---------------------------------------------------------------- empty-state

    private static function emptyState(): array
    {
        $table = '<div class="tbl-wrap"><table class="tbl"><thead><tr><th>{t:th_name}</th><th>{t:th_status}</th></tr></thead><tbody>';

        return [
            'usage' => self::tokens(<<<'BLADE'
                <x-empty-state />
                <x-empty-state text="{t:es_custom}" />
                <x-empty-state :colspan="4" />
                BLADE),
            'empty' => self::demo('empty-state.default', '<x-empty-state />'),
            'data' => [
                self::demo('empty-state.custom', '<x-empty-state text="{t:es_custom}" />'),
                self::demo('empty-state.table', $table.'<x-empty-state :colspan="2" /></tbody></table></div>'),
                self::demo('empty-state.list_with_data', '<ul class="divide-y">@forelse ($items as $item)<li class="py-2 text-sm">{{ $item }}</li>@empty<x-empty-state />@endforelse</ul>', ['items' => [__('components_gallery.sample.item_1'), __('components_gallery.sample.item_2'), __('components_gallery.sample.item_3')]]),
                self::demo('empty-state.list_without_data', '<ul class="divide-y">@forelse ($items as $item)<li class="py-2 text-sm">{{ $item }}</li>@empty<x-empty-state text="{t:es_custom}" />@endforelse</ul>', ['items' => []]),
            ],
        ];
    }

    // ---------------------------------------------------------------- page-header

    private static function pageHeader(): array
    {
        $actions = '<a href="#" class="btn-outline">{t:action_export}</a><a href="#" class="btn-primary">{t:action_new}</a>';

        return [
            'usage' => self::tokens(<<<'BLADE'
                <x-page-header title="{t:ph_title}" subtitle="{t:ph_subtitle}">
                    <x-slot:badge><x-badge value="active" /></x-slot:badge>
                    <x-slot:meta><p class="text-xs text-gray-500">{t:ph_meta}</p></x-slot:meta>
                    <a href="#" class="btn-primary">{t:action_new}</a>
                </x-page-header>
                BLADE),
            'empty' => self::demo('page-header.title_only', '<x-page-header title="{t:ph_title}" />'),
            'data' => [
                self::demo('page-header.subtitle', '<x-page-header title="{t:ph_title}" subtitle="{t:ph_subtitle}" />'),
                self::demo('page-header.actions', '<x-page-header title="{t:ph_title}" subtitle="{t:ph_subtitle}">'.$actions.'</x-page-header>'),
                self::demo('page-header.badge_meta', '<x-page-header title="{t:ph_title}" subtitle="{t:ph_subtitle}"><x-slot:badge><x-badge value="active" /><x-badge value="high" :icon="true" /></x-slot:badge><x-slot:meta><p class="mt-2 text-xs text-gray-500">{t:ph_meta}</p></x-slot:meta>'.$actions.'</x-page-header>'),
                self::demo('page-header.long', '<div class="max-w-md"><x-page-header title="{t:ph_long_title}" subtitle="{t:ph_subtitle}">'.$actions.'</x-page-header></div>'),
            ],
        ];
    }

    // ---------------------------------------------------------------- rich-styles

    private static function richStyles(): array
    {
        $body = '<h2>{t:rich_h2}</h2><p>{t:rich_p}</p><ul><li>{t:item_1}</li><li>{t:item_2}</li></ul><blockquote>{t:rich_quote}</blockquote><pre><code>{t:rich_code}</code></pre>';

        return [
            'usage' => self::tokens(<<<'BLADE'
                <x-rich-styles />
                <div class="rich-content"> ... </div>
                BLADE),
            'empty' => self::demo('rich-styles.empty', '<x-rich-styles /><div class="rich-content rounded border border-dashed p-2 text-sm"></div>'),
            'data' => [
                self::demo('rich-styles.content', '<x-rich-styles /><div class="rich-content text-sm">'.$body.'</div>'),
                self::demo('rich-styles.rtl', '<x-rich-styles /><div class="rich-content text-sm" dir="rtl">'.$body.'</div>'),
                self::demo('rich-styles.ltr', '<x-rich-styles /><div class="rich-content text-sm" dir="ltr">'.$body.'</div>'),
            ],
        ];
    }

    // ---------------------------------------------------------------- helpers

    /**
     * @param  array<string, mixed>  $vars
     * @param  array{errors?: array<string, string>, session?: array<string, string>, input?: ?string, prelude?: string}  $extra
     * @return array<string, mixed>
     */
    private static function demo(string $id, string $code, array $vars = [], array $extra = []): array
    {
        $key = 'components_gallery.demos.'.$id;

        return [
            'id' => $id,
            'title' => __($key),
            'note' => Lang::has($key.'_note') ? __($key.'_note') : null,
            'code' => self::tokens(trim($code)),
            'prelude' => $extra['prelude'] ?? null,
            'vars' => $vars,
            'session' => $extra['session'] ?? [],
            'errors' => $extra['errors'] ?? [],
            'input' => $extra['input'] ?? null,
        ];
    }

    /** Replaces {t:name} with the sample text of the current language. */
    private static function tokens(string $code): string
    {
        return (string) preg_replace_callback(
            '/\{t:([a-z0-9_]+)\}/',
            static fn (array $m): string => __('components_gallery.sample.'.$m[1]),
            $code,
        );
    }
}
