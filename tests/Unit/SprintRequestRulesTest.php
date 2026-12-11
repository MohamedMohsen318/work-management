<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Requests\StoreSprintRequest;
use App\Http\Requests\UpdateSprintRequest;
use App\Models\Sprint;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\Rules\Unique;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The field rules of the two sprint forms, without a database. Rules that need one (unique, exists) and the
 * overlap check are covered by SprintFormExamplesTest and SprintUpdateRulesTest.
 */
class SprintRequestRulesTest extends TestCase
{
    private const SHARED_FIELDS = ['name', 'goal', 'start_date', 'end_date'];

    /** @return array<string, array{0: class-string}> */
    public static function requests(): array
    {
        return ['store' => [StoreSprintRequest::class], 'update' => [UpdateSprintRequest::class]];
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function dates(): array
    {
        return [
            'plain date' => ['2030-03-10', true],
            'end of year' => ['2030-12-31', true],
            'leap day' => ['2028-02-29', true],
            'day-first' => ['10/03/2030', false],
            'slashes' => ['2030/03/10', false],
            'relative word' => ['tomorrow', false],
            'not a date' => ['not-a-date', false],
            'impossible day' => ['2030-02-30', false],
            'no leap day' => ['2029-02-29', false],
            'month 13' => ['2030-13-01', false],
            'with a time' => ['2030-03-10 10:00', false],
            'iso timestamp' => ['2030-03-10T00:00:00', false],
            'empty' => ['', false],
        ];
    }

    /** @return array<string, mixed> */
    private function base(): array
    {
        return ['name' => 'Web Platform – Sprint 12', 'goal' => 'Deliver the user profile v2 features.', 'start_date' => '2030-03-10', 'end_date' => '2030-03-21'];
    }

    /**
     * @param  class-string  $class
     * @return array<string, array<int, mixed>>
     */
    private function rulesOf(string $class): array
    {
        $request = $class::create('/', 'POST');

        if ($class === UpdateSprintRequest::class) {
            $sprint = (new Sprint)->forceFill(['id' => 5, 'team_id' => 1]);
            $request->setRouteResolver(fn () => new class($sprint)
            {
                public function __construct(private Sprint $sprint) {}

                public function parameter(string $key, mixed $default = null): mixed
                {
                    return $key === 'sprint' ? $this->sprint : $default;
                }
            });
        }

        return $request->rules();
    }

    /**
     * @param  class-string  $class
     * @param  array<string, mixed>  $input
     */
    private function errors(string $class, array $input): MessageBag
    {
        $rules = [];

        foreach ($this->rulesOf($class) as $field => $fieldRules) {
            $rules[$field] = array_values(array_filter(
                $fieldRules,
                static fn (mixed $rule): bool => ! $rule instanceof Unique && ! (is_string($rule) && str_starts_with($rule, 'exists:')),
            ));
        }

        return Validator::make($input, $rules)->errors();
    }

    #[DataProvider('requests')]
    public function test_a_valid_payload_passes(string $class): void
    {
        $this->assertTrue($this->errors($class, $this->base() + ['team_id' => 1, 'status' => 'planned'])->isEmpty());
    }

    /** @param class-string $class */
    #[DataProvider('requests')]
    public function test_dates_must_be_written_as_year_month_day(string $class): void
    {
        foreach (self::dates() as $label => [$value, $valid]) {
            foreach (['start_date', 'end_date'] as $field) {
                $input = [$field => $value] + $this->base();
                // the end date is compared with the start date, so keep the other side comfortably valid
                if ($field === 'end_date') {
                    $input['start_date'] = '2000-01-01';
                }

                $this->assertSame(! $valid, $this->errors($class, $input)->has($field), "$label as $field");
            }
        }
    }

    /** @param class-string $class */
    #[DataProvider('requests')]
    public function test_the_end_date_may_equal_but_not_precede_the_start_date(string $class): void
    {
        $this->assertFalse($this->errors($class, ['start_date' => '2030-03-10', 'end_date' => '2030-03-10'] + $this->base())->has('end_date'));
        $this->assertTrue($this->errors($class, ['start_date' => '2030-03-10', 'end_date' => '2030-03-09'] + $this->base())->has('end_date'));
    }

    /** @param class-string $class */
    #[DataProvider('requests')]
    public function test_name_and_goal_length_limits(string $class): void
    {
        $cases = [
            ['name', 4, false], ['name', 5, true], ['name', 120, true], ['name', 121, false],
            ['goal', 14, false], ['goal', 15, true], ['goal', 1000, true], ['goal', 1001, false],
        ];

        foreach ($cases as [$field, $length, $valid]) {
            $errors = $this->errors($class, [$field => str_repeat('x', $length)] + $this->base());

            $this->assertSame(! $valid, $errors->has($field), "$field with $length characters");
        }

        foreach (['name', 'goal'] as $field) {
            $this->assertTrue($this->errors($class, [$field => ''] + $this->base())->has($field), "$field is required");
        }
    }

    public function test_a_new_sprint_can_only_start_planned_or_active(): void
    {
        foreach (['planned' => true, 'active' => true, 'completed' => false, 'cancelled' => false, 'Active' => false, '' => false] as $status => $valid) {
            $errors = $this->errors(StoreSprintRequest::class, ['status' => (string) $status, 'team_id' => 1] + $this->base());

            $this->assertSame(! $valid, $errors->has('status'), "status '$status'");
        }
    }

    public function test_the_update_form_does_not_accept_a_team_or_a_status(): void
    {
        $this->assertSame(['name', 'goal', 'start_date', 'end_date'], array_keys($this->rulesOf(UpdateSprintRequest::class)));
    }

    public function test_both_forms_share_the_same_name_goal_and_date_rules(): void
    {
        $store = $this->normalised($this->rulesOf(StoreSprintRequest::class));
        $update = $this->normalised($this->rulesOf(UpdateSprintRequest::class));

        foreach (self::SHARED_FIELDS as $field) {
            $this->assertSame($store[$field], $update[$field], "$field must be validated the same way when creating and editing");
        }
    }

    /** @param class-string $class */
    #[DataProvider('requests')]
    public function test_the_name_unique_rule_matches_the_database_constraint_and_ignores_no_row(string $class): void
    {
        $unique = collect($this->rulesOf($class)['name'])->first(fn (mixed $rule): bool => $rule instanceof Unique);

        $this->assertInstanceOf(Unique::class, $unique);
        $this->assertStringNotContainsString('deleted_at', (string) $unique, 'deleted sprints keep their names, like the unique index does');
        $this->assertStringContainsString('team_id', (string) $unique, 'names are unique per team');
    }

    /**
     * @param  array<string, array<int, mixed>>  $rules
     * @return array<string, array<int, string>>
     */
    private function normalised(array $rules): array
    {
        return array_map(
            static fn (array $fieldRules): array => array_map(static fn (mixed $rule): string => $rule instanceof Unique ? 'unique:sprints,name' : (string) $rule, $fieldRules),
            $rules,
        );
    }
}
