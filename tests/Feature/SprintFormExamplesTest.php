<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\SprintStatus;
use App\Http\Requests\StoreSprintRequest;
use App\Models\Sprint;
use App\Models\Team;
use App\Services\Operations\Work\SprintFieldExamples as Examples;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Replays every documented example of the "new sprint" form against the real StoreSprintRequest (through
 * the real route), so the examples shown to users cannot drift away from the validation rules.
 */
class SprintFormExamplesTest extends TestCase
{
    use RefreshDatabase;

    /** @return iterable<string, array{0: array<string, mixed>}> */
    public static function examples(): iterable
    {
        foreach (Examples::all() as $i => $example) {
            yield sprintf('%02d %s / %s (%s)', $i + 1, $example['group'], $example['reason'], $example['outcome']) => [$example];
        }
    }

    /** @param array<string, mixed> $example */
    #[DataProvider('examples')]
    public function test_example_behaves_as_documented(array $example): void
    {
        $team = Team::factory()->create();
        $this->seedContext($example['context'], $team);
        $this->signIn('projectManager');
        $before = Sprint::query()->count();

        $response = $this->post(route('sprints.store'), $this->payload($example['input'], $team));

        match ($example['outcome']) {
            Examples::OUTCOME_ACCEPTED => $this->assertAccepted($response, $before),
            Examples::OUTCOME_INVALID => $this->assertInvalid($response, (string) $example['error'], $before),
            Examples::OUTCOME_REFUSED => $this->assertRefused($response, $before),
        };
    }

    public function test_every_validated_field_has_an_accepted_and_a_rejected_example(): void
    {
        $fields = array_keys((new StoreSprintRequest)->rules());

        foreach ($fields as $field) {
            $forField = array_filter(Examples::all(), fn (array $e): bool => $e['field'] === $field);

            $this->assertNotEmpty(array_filter($forField, fn (array $e): bool => $e['outcome'] === Examples::OUTCOME_ACCEPTED), "$field has no accepted example");
            $this->assertNotEmpty(array_filter($forField, fn (array $e): bool => $e['outcome'] === Examples::OUTCOME_INVALID), "$field has no rejected example");
        }
    }

    public function test_every_example_group_and_reason_is_translated_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $locale) {
            foreach (Examples::GROUPS as $group) {
                $this->assertTrue(app('translator')->has("sprint_examples.fields.$group", $locale, false), "$locale: fields.$group");
                $this->assertTrue(app('translator')->has("sprint_examples.rules.$group", $locale, false), "$locale: rules.$group");
            }

            foreach (Examples::reasonCodes() as $code) {
                $this->assertTrue(app('translator')->has("sprint_examples.reasons.$code", $locale, false), "$locale: reasons.$code");
            }
        }
    }

    public function test_the_create_form_lists_the_examples_in_both_languages(): void
    {
        $user = $this->signIn('projectManager');

        $this->get(route('sprints.create'))->assertOk()
            ->assertSeeText(trans('sprint_examples.title', [], 'en'))
            ->assertSeeText(Examples::BASE_NAME);

        $user->update(['locale' => 'ar']);

        $this->get(route('sprints.create'))->assertOk()
            ->assertSeeText(trans('sprint_examples.title', [], 'ar'))
            ->assertSeeText(trans('sprint_examples.fields.overlap', [], 'ar'));
    }

    public function test_the_edit_form_does_not_show_the_create_form_examples(): void
    {
        $pm = $this->signIn('projectManager');
        $sprint = Sprint::factory()->create(['team_id' => $pm->team_id]); // the manager edits inside their own team

        $this->get(route('sprints.edit', $sprint))->assertOk()
            ->assertDontSeeText(trans('sprint_examples.title', [], 'en'));
    }

    private function seedContext(string $context, Team $team): void
    {
        $existing = ['name' => Examples::EXISTING_NAME, 'start_date' => Examples::EXISTING_START, 'end_date' => Examples::EXISTING_END];

        match ($context) {
            Examples::CTX_NONE => null,
            Examples::CTX_PLANNED => Sprint::factory()->create($existing + ['team_id' => $team->id]),
            Examples::CTX_ACTIVE => Sprint::factory()->active()->create($existing + ['team_id' => $team->id]),
            Examples::CTX_COMPLETED => Sprint::factory()->completed()->create($existing + ['team_id' => $team->id]),
            Examples::CTX_CANCELLED => Sprint::factory()->status(SprintStatus::Cancelled)->create($existing + ['team_id' => $team->id]),
            Examples::CTX_DELETED => Sprint::factory()->create($existing + ['team_id' => $team->id])->delete(),
            Examples::CTX_OTHER_TEAM => Sprint::factory()->create($existing + ['team_id' => Team::factory()->create()->id]),
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function payload(array $input, Team $team): array
    {
        $payload = array_replace(Examples::basePayload(), $input);

        return array_map(fn (mixed $value): mixed => $value === Examples::TEAM ? $team->id : $value, $payload);
    }

    private function assertAccepted(TestResponse $response, int $before): void
    {
        $response->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame($before + 1, Sprint::query()->count(), 'an accepted example must create exactly one sprint');
    }

    private function assertInvalid(TestResponse $response, string $field, int $before): void
    {
        $response->assertSessionHasErrors($field);
        $this->assertSame($before, Sprint::query()->count(), 'a rejected example must not create a sprint');
    }

    private function assertRefused(TestResponse $response, int $before): void
    {
        $response->assertSessionHasNoErrors()->assertSessionHas('error');
        $this->assertSame($before, Sprint::query()->count(), 'a refused example must not create a sprint');
    }
}
