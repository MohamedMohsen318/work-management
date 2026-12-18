<?php

declare(strict_types=1);

namespace App\Services\Operations\Work;

use App\Http\Requests\StoreSprintRequest;

/**
 * Accepted / rejected examples for every field of the "new sprint" form.
 *
 * The numeric limits (min / max length) are read from StoreSprintRequest::rules(), and the boundary
 * examples are built from them. Every example is also replayed against the real form request by
 * tests/Feature/SprintFormExamplesTest.php, so an example can never silently disagree with the rules.
 *
 * @phpstan-type Example array{
 *     field: string,
 *     group: string,
 *     reason: string,
 *     input: array<string, mixed>,
 *     outcome: string,
 *     error: string|null,
 *     context: string,
 *     display: string|null
 * }
 */
final class SprintFieldExamples
{
    /** Placeholder for the id of the team created by the caller. */
    public const TEAM = '{team}';

    public const OUTCOME_ACCEPTED = 'accepted';

    public const OUTCOME_INVALID = 'invalid';

    /** Passes validation but SprintService refuses it. */
    public const OUTCOME_REFUSED = 'refused';

    public const CTX_NONE = 'none';

    public const CTX_PLANNED = 'planned';

    public const CTX_ACTIVE = 'active';

    public const CTX_COMPLETED = 'completed';

    public const CTX_CANCELLED = 'cancelled';

    public const CTX_DELETED = 'deleted';

    public const CTX_OTHER_TEAM = 'other_team';

    /** The sprint that already exists in every context other than "none". */
    public const EXISTING_NAME = 'Existing Sprint';

    public const EXISTING_START = '2030-05-01';

    public const EXISTING_END = '2030-05-14';

    public const BASE_NAME = 'Web Platform – Sprint 12';

    public const BASE_GOAL = 'Deliver the user profile v2 features and fix defects.';

    public const BASE_START = '2030-03-10';

    public const BASE_END = '2030-03-21';

    /** Display order of the groups on the form. */
    public const GROUPS = ['name', 'goal', 'team_id', 'status', 'dates', 'overlap'];

    /** @return array<string, mixed> a payload that StoreSprintRequest accepts when no context exists */
    public static function basePayload(): array
    {
        return [
            'name' => self::BASE_NAME,
            'team_id' => self::TEAM,
            'goal' => self::BASE_GOAL,
            'status' => 'planned',
            'start_date' => self::BASE_START,
            'end_date' => self::BASE_END,
        ];
    }

    /**
     * Length limits read from the live rules. A missing bound is null (its boundary examples are skipped).
     *
     * @return array{name: array{min: int|null, max: int|null}, goal: array{min: int|null, max: int|null}}
     */
    public static function limits(): array
    {
        $rules = (new StoreSprintRequest)->rules();

        return [
            'name' => ['min' => self::bound($rules['name'] ?? [], 'min'), 'max' => self::bound($rules['name'] ?? [], 'max')],
            'goal' => ['min' => self::bound($rules['goal'] ?? [], 'min'), 'max' => self::bound($rules['goal'] ?? [], 'max')],
        ];
    }

    /**
     * Every example, including the boundary ones that are only used by the tests.
     *
     * @return list<Example>
     */
    public static function all(): array
    {
        $limits = self::limits();
        $cases = [];

        foreach (['name' => 'S', 'goal' => 'g'] as $field => $char) {
            $min = $limits[$field]['min'];
            $max = $limits[$field]['max'];

            if ($min !== null) {
                $cases[] = self::accepted($field, $field, 'ok_min', [$field => str_repeat($char, $min)]);
                $cases[] = self::invalid($field, $field, 'bad_blank', [$field => ''], display: '@empty');
                $cases[] = self::invalid($field, $field, 'bad_spaces', [$field => '     ']);
            }

            if ($min !== null && $min > 1) {
                $cases[] = self::invalid($field, $field, 'bad_short', [$field => str_repeat($char, $min - 1)]);
                $cases[] = self::invalid($field, $field, 'bad_short_padded', [$field => '  '.str_repeat($char, $min - 1).'  ']);
            }

            if ($max !== null) {
                $cases[] = self::accepted($field, $field, 'ok_max', [$field => str_repeat($char, $max)]);
                $cases[] = self::invalid($field, $field, 'bad_long', [$field => str_repeat($char, $max + 1)]);
            }
        }

        if ($limits['name']['min'] !== null) {
            $cases[] = self::accepted('name', 'name', 'ok_trimmed', ['name' => '  '.str_repeat('S', $limits['name']['min']).'  ']);
        }

        // name
        $cases[] = self::accepted('name', 'name', 'ok_typical', ['name' => self::BASE_NAME], display: self::BASE_NAME);
        $cases[] = self::accepted('name', 'name', 'ok_arabic', ['name' => 'سبرنت التوسع - ديسمبر'], display: 'سبرنت التوسع - ديسمبر');
        $cases[] = self::accepted('name', 'name', 'ok_other_team', ['name' => self::EXISTING_NAME], self::CTX_OTHER_TEAM, display: self::EXISTING_NAME);
        $cases[] = self::invalid('name', 'name', 'bad_short', ['name' => 'S12'], display: 'S12');
        $cases[] = self::invalid('name', 'name', 'bad_duplicate', ['name' => self::EXISTING_NAME], context: self::CTX_PLANNED, display: self::EXISTING_NAME);
        $cases[] = self::invalid('name', 'name', 'bad_duplicate_closed', ['name' => self::EXISTING_NAME], context: self::CTX_COMPLETED, display: self::EXISTING_NAME);
        $cases[] = self::invalid('name', 'name', 'bad_duplicate_deleted', ['name' => self::EXISTING_NAME], context: self::CTX_DELETED, display: self::EXISTING_NAME);

        // goal
        $cases[] = self::accepted('goal', 'goal', 'ok_typical', ['goal' => self::BASE_GOAL], display: self::BASE_GOAL);
        $cases[] = self::accepted('goal', 'goal', 'ok_arabic', ['goal' => 'تسليم الإصدار الثاني من الملف الشخصي وإصلاح العيوب الرئيسية'], display: 'تسليم الإصدار الثاني من الملف الشخصي وإصلاح العيوب الرئيسية');
        $cases[] = self::accepted('goal', 'goal', 'ok_multiline', ['goal' => "Ship the new profile page.\nFix the top three defects."]);
        $cases[] = self::invalid('goal', 'goal', 'bad_short', ['goal' => 'Fix stuff'], display: 'Fix stuff');

        // team
        $cases[] = self::accepted('team_id', 'team_id', 'ok_existing', ['team_id' => self::TEAM], display: '@team_existing');
        $cases[] = self::invalid('team_id', 'team_id', 'bad_missing', ['team_id' => null], display: '@empty');
        $cases[] = self::invalid('team_id', 'team_id', 'bad_not_integer', ['team_id' => 'abc'], display: 'abc');
        $cases[] = self::invalid('team_id', 'team_id', 'bad_decimal', ['team_id' => '1.5']);
        $cases[] = self::invalid('team_id', 'team_id', 'bad_unknown', ['team_id' => '999999'], display: '999999');

        // status
        $cases[] = self::accepted('status', 'status', 'ok_planned', ['status' => 'planned'], display: 'planned');
        $cases[] = self::accepted('status', 'status', 'ok_active', ['status' => 'active'], display: 'active');
        $cases[] = self::invalid('status', 'status', 'bad_completed', ['status' => 'completed'], display: 'completed');
        $cases[] = self::invalid('status', 'status', 'bad_cancelled', ['status' => 'cancelled']);
        $cases[] = self::invalid('status', 'status', 'bad_case', ['status' => 'Active'], display: 'Active');
        $cases[] = self::invalid('status', 'status', 'bad_unknown', ['status' => 'archived']);
        $cases[] = self::invalid('status', 'status', 'bad_blank', ['status' => '']);
        $cases[] = self::refused('status', 'status', 'refused_active_exists', ['status' => 'active'], self::CTX_ACTIVE, display: 'active');

        // dates
        $cases[] = self::accepted('start_date', 'dates', 'ok_typical', [], display: self::BASE_START.' → '.self::BASE_END);
        $cases[] = self::accepted('end_date', 'dates', 'ok_one_day', ['start_date' => self::BASE_START, 'end_date' => self::BASE_START], display: self::BASE_START.' → '.self::BASE_START);
        $cases[] = self::accepted('start_date', 'dates', 'ok_past', ['start_date' => '2020-01-06', 'end_date' => '2020-01-17']);
        $cases[] = self::accepted('end_date', 'dates', 'ok_long', ['start_date' => '2030-01-01', 'end_date' => '2030-12-31'], display: '2030-01-01 → 2030-12-31');
        $cases[] = self::invalid('start_date', 'dates', 'bad_start_missing', ['start_date' => null]);
        $cases[] = self::invalid('end_date', 'dates', 'bad_end_missing', ['end_date' => null]);
        $cases[] = self::invalid('end_date', 'dates', 'bad_end_before', ['start_date' => self::BASE_END, 'end_date' => self::BASE_START], display: self::BASE_END.' → '.self::BASE_START);
        $cases[] = self::invalid('start_date', 'dates', 'bad_not_a_date', ['start_date' => 'not-a-date'], display: 'not-a-date');
        $cases[] = self::invalid('start_date', 'dates', 'bad_wrong_format', ['start_date' => '10/03/2030', 'end_date' => '21/03/2030'], display: '10/03/2030');
        $cases[] = self::invalid('start_date', 'dates', 'bad_relative_date', ['start_date' => 'tomorrow'], display: 'tomorrow');
        $cases[] = self::invalid('start_date', 'dates', 'bad_impossible_date', ['start_date' => '2030-02-30', 'end_date' => self::BASE_END], display: '2030-02-30');

        // overlap: the existing sprint always spans EXISTING_START .. EXISTING_END (both days count)
        $cases[] = self::accepted('start_date', 'overlap', 'ok_next_day', ['start_date' => '2030-05-15', 'end_date' => '2030-05-28'], self::CTX_PLANNED, display: '2030-05-15 → 2030-05-28');
        $cases[] = self::accepted('start_date', 'overlap', 'ok_day_before', ['start_date' => '2030-04-17', 'end_date' => '2030-04-30'], self::CTX_PLANNED);
        $cases[] = self::accepted('start_date', 'overlap', 'ok_closed_sprint', ['start_date' => '2030-05-05', 'end_date' => '2030-05-10'], self::CTX_COMPLETED, display: '2030-05-05 → 2030-05-10');
        $cases[] = self::accepted('start_date', 'overlap', 'ok_cancelled', ['start_date' => '2030-05-05', 'end_date' => '2030-05-10'], self::CTX_CANCELLED);
        $cases[] = self::accepted('start_date', 'overlap', 'ok_other_team', ['start_date' => '2030-05-05', 'end_date' => '2030-05-10'], self::CTX_OTHER_TEAM, display: '2030-05-05 → 2030-05-10');
        $cases[] = self::accepted('start_date', 'overlap', 'ok_deleted', ['start_date' => '2030-05-05', 'end_date' => '2030-05-10'], self::CTX_DELETED);
        $cases[] = self::invalid('start_date', 'overlap', 'bad_shared_last_day', ['start_date' => '2030-05-14', 'end_date' => '2030-05-25'], context: self::CTX_PLANNED, display: '2030-05-14 → 2030-05-25');
        $cases[] = self::invalid('start_date', 'overlap', 'bad_shared_first_day', ['start_date' => '2030-04-20', 'end_date' => '2030-05-01'], context: self::CTX_PLANNED);
        $cases[] = self::invalid('start_date', 'overlap', 'bad_inside', ['start_date' => '2030-05-05', 'end_date' => '2030-05-10'], context: self::CTX_PLANNED, display: '2030-05-05 → 2030-05-10');
        $cases[] = self::invalid('start_date', 'overlap', 'bad_contains', ['start_date' => '2030-04-20', 'end_date' => '2030-05-20'], context: self::CTX_PLANNED);
        $cases[] = self::invalid('start_date', 'overlap', 'bad_identical', ['start_date' => self::EXISTING_START, 'end_date' => self::EXISTING_END], context: self::CTX_PLANNED);
        $cases[] = self::invalid('start_date', 'overlap', 'bad_active', ['start_date' => '2030-05-05', 'end_date' => '2030-05-10'], context: self::CTX_ACTIVE);

        return $cases;
    }

    /**
     * Ready-to-render, translated examples for the create form (only the ones that have a display value).
     *
     * @return list<array{key: string, label: string, rule: string, items: list<array{accepted: bool, status: string, display: string, reason: string, context: string|null}>}>
     */
    public static function forForm(): array
    {
        $limits = self::limits();
        $groups = [];

        foreach (self::GROUPS as $group) {
            $params = array_filter($limits[$group] ?? [], static fn (?int $v): bool => $v !== null);
            $items = [];

            foreach (self::all() as $example) {
                if ($example['group'] !== $group || $example['display'] === null) {
                    continue;
                }

                $accepted = $example['outcome'] === self::OUTCOME_ACCEPTED;

                $items[] = [
                    'accepted' => $accepted,
                    'status' => __('sprint_examples.'.($accepted ? 'accepted' : ($example['outcome'] === self::OUTCOME_REFUSED ? 'refused' : 'rejected'))),
                    'display' => self::resolveDisplay($example['display']),
                    'reason' => (string) __('sprint_examples.reasons.'.$group.'.'.$example['reason'], $params),
                    'context' => $example['context'] === self::CTX_NONE ? null : (string) __('sprint_examples.contexts.'.$example['context'], ['start' => self::EXISTING_START, 'end' => self::EXISTING_END]),
                ];
            }

            // Accepted examples first; usort is stable since PHP 8.0, so the order inside each kind is kept.
            usort($items, static fn (array $a, array $b): int => (int) $b['accepted'] <=> (int) $a['accepted']);

            $groups[] = [
                'key' => $group,
                'label' => (string) __('sprint_examples.fields.'.$group),
                'rule' => (string) __('sprint_examples.rules.'.$group, $params),
                'items' => $items,
            ];
        }

        return $groups;
    }

    /** @return list<string> "group.reason" codes used by any example (the translation files must define all of them) */
    public static function reasonCodes(): array
    {
        return array_values(array_unique(array_map(static fn (array $e): string => $e['group'].'.'.$e['reason'], self::all())));
    }

    private static function resolveDisplay(string $display): string
    {
        return match ($display) {
            '@empty' => (string) __('sprint_examples.displays.empty'),
            '@spaces' => (string) __('sprint_examples.displays.spaces'),
            '@team_existing' => (string) __('sprint_examples.displays.team_existing'),
            default => $display,
        };
    }

    /** @param list<mixed> $rules */
    private static function bound(array $rules, string $key): ?int
    {
        foreach ($rules as $rule) {
            if (is_string($rule) && str_starts_with($rule, $key.':')) {
                return (int) substr($rule, strlen($key) + 1);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return Example
     */
    private static function accepted(string $field, string $group, string $reason, array $input, string $context = self::CTX_NONE, ?string $display = null): array
    {
        return ['field' => $field, 'group' => $group, 'reason' => $reason, 'input' => $input, 'outcome' => self::OUTCOME_ACCEPTED, 'error' => null, 'context' => $context, 'display' => $display];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return Example
     */
    private static function invalid(string $field, string $group, string $reason, array $input, string $context = self::CTX_NONE, ?string $display = null): array
    {
        return ['field' => $field, 'group' => $group, 'reason' => $reason, 'input' => $input, 'outcome' => self::OUTCOME_INVALID, 'error' => $field, 'context' => $context, 'display' => $display];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return Example
     */
    private static function refused(string $field, string $group, string $reason, array $input, string $context, ?string $display = null): array
    {
        return ['field' => $field, 'group' => $group, 'reason' => $reason, 'input' => $input, 'outcome' => self::OUTCOME_REFUSED, 'error' => null, 'context' => $context, 'display' => $display];
    }
}
