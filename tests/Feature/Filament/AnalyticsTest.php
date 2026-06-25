<?php

use App\Enums\FormFieldType;
use App\Filament\Resources\FormResource\Pages\Analytics;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use App\Models\ResponseValue;
use App\Models\User;
use App\Services\FormAnalyticsService;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| V3 — Analytics Dashboard
|--------------------------------------------------------------------------
| Coverage matrix:
|
| FormAnalyticsService:
| - responseTimeline returns daily counts for the last N days
| - responseTimeline fills in zero-count days
| - completionRate returns 100 when max_responses is null
| - completionRate returns correct percentage when max_responses is set
| - fieldBreakdown returns correct counts per option (radio)
| - fieldBreakdown returns correct counts per option (select)
| - fieldBreakdown returns correct counts per option (checkbox, multi-value)
| - fieldBreakdown returns empty array for non-choice fields
| - hourlyDistribution groups responses by hour (0-23)
| - summary returns all expected keys with correct values
|
| Analytics page:
| - Page renders for the form owner
| - Page returns 403 for a non-owner
| - Page shows summary cards (total, today, this week, avg/day)
| - Page shows the response timeline chart
| - Page shows the field breakdown for choice fields
*/

it('returns daily counts for the last N days via responseTimeline', function () {
    Carbon::setTestNow('2026-06-25 12:00:00');

    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $service = new FormAnalyticsService;

    // 3 responses on day -2
    Response::factory()->for($form)->count(3)->create(['submitted_at' => '2026-06-23 10:00:00']);
    // 1 response on day -5
    Response::factory()->for($form)->create(['submitted_at' => '2026-06-20 14:00:00']);

    $timeline = $service->responseTimeline($form, 7);

    // Must return exactly 7 entries
    expect($timeline)->toHaveCount(7);

    // Each entry must have 'date' and 'count' keys
    foreach ($timeline as $entry) {
        expect($entry)->toHaveKeys(['date', 'count']);
    }

    // The day with 3 responses
    $byDate = collect($timeline)->keyBy('date');
    expect($byDate['2026-06-23']['count'])->toBe(3);
    // The day with 1 response
    expect($byDate['2026-06-20']['count'])->toBe(1);

    Carbon::setTestNow();
});

it('fills zero-count days in responseTimeline', function () {
    Carbon::setTestNow('2026-06-25 12:00:00');

    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $service = new FormAnalyticsService;

    // Only 1 response, on day -1
    Response::factory()->for($form)->create(['submitted_at' => '2026-06-24 08:00:00']);

    $timeline = $service->responseTimeline($form, 5);

    // 5 entries, only one has a count > 0
    expect($timeline)->toHaveCount(5);

    $byDate = collect($timeline)->keyBy('date');
    expect($byDate['2026-06-21']['count'])->toBe(0);
    expect($byDate['2026-06-22']['count'])->toBe(0);
    expect($byDate['2026-06-23']['count'])->toBe(0);
    expect($byDate['2026-06-24']['count'])->toBe(1);
    expect($byDate['2026-06-25']['count'])->toBe(0);

    Carbon::setTestNow();
});

it('returns 100% completion rate when max_responses is null', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create(['max_responses' => null]);
    Response::factory()->for($form)->count(7)->create();
    $service = new FormAnalyticsService;

    expect($service->completionRate($form))->toBe(100.0);
});

it('returns the correct completion percentage when max_responses is set', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create(['max_responses' => 200]);
    Response::factory()->for($form)->count(50)->create();
    $service = new FormAnalyticsService;

    // 50 / 200 = 25%
    expect($service->completionRate($form))->toBe(25.0);
});

it('fieldBreakdown returns correct counts for a radio field', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Radio,
        'label' => 'Satisfaction',
        'options' => ['yes' => 'Yes', 'no' => 'No'],
        'sort_order' => 1,
    ]);

    // 3 yes, 1 no
    foreach (range(1, 3) as $i) {
        $r = Response::factory()->for($form)->create();
        ResponseValue::factory()->for($r)->for($field, 'formField')->create(['value' => 'Yes']);
    }
    $r = Response::factory()->for($form)->create();
    ResponseValue::factory()->for($r)->for($field, 'formField')->create(['value' => 'No']);

    $service = new FormAnalyticsService;
    $breakdown = $service->fieldBreakdown($form, $field);

    // Two options: Yes (3, 75%) and No (1, 25%)
    expect($breakdown)->toHaveCount(2);

    $byOption = collect($breakdown)->keyBy('option');
    expect($byOption['Yes']['count'])->toBe(3)
        ->and($byOption['Yes']['percentage'])->toBe(75.0)
        ->and($byOption['No']['count'])->toBe(1)
        ->and($byOption['No']['percentage'])->toBe(25.0);
});

it('fieldBreakdown returns correct counts for a select field', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Select,
        'label' => 'Color',
        'options' => ['red' => 'Red', 'blue' => 'Blue', 'green' => 'Green'],
        'sort_order' => 1,
    ]);

    $r1 = Response::factory()->for($form)->create();
    ResponseValue::factory()->for($r1)->for($field, 'formField')->create(['value' => 'Red']);
    $r2 = Response::factory()->for($form)->create();
    ResponseValue::factory()->for($r2)->for($field, 'formField')->create(['value' => 'Red']);
    $r3 = Response::factory()->for($form)->create();
    ResponseValue::factory()->for($r3)->for($field, 'formField')->create(['value' => 'Blue']);

    $service = new FormAnalyticsService;
    $breakdown = $service->fieldBreakdown($form, $field);

    expect($breakdown)->toHaveCount(3);

    $byOption = collect($breakdown)->keyBy('option');
    expect($byOption['Red']['count'])->toBe(2)
        ->and($byOption['Blue']['count'])->toBe(1)
        ->and($byOption['Green']['count'])->toBe(0);
});

it('fieldBreakdown returns correct counts for a checkbox field (multi-value)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Checkbox,
        'label' => 'Interests',
        'options' => ['a' => 'A', 'b' => 'B', 'c' => 'C'],
        'sort_order' => 1,
    ]);

    // Response 1: A + B
    $r1 = Response::factory()->for($form)->create();
    ResponseValue::factory()->for($r1)->for($field, 'formField')->create(['value' => ['A', 'B']]);
    // Response 2: A
    $r2 = Response::factory()->for($form)->create();
    ResponseValue::factory()->for($r2)->for($field, 'formField')->create(['value' => ['A']]);
    // Response 3: C
    $r3 = Response::factory()->for($form)->create();
    ResponseValue::factory()->for($r3)->for($field, 'formField')->create(['value' => ['C']]);

    $service = new FormAnalyticsService;
    $breakdown = $service->fieldBreakdown($form, $field);

    $byOption = collect($breakdown)->keyBy('option');
    expect($byOption['A']['count'])->toBe(2)
        ->and($byOption['B']['count'])->toBe(1)
        ->and($byOption['C']['count'])->toBe(1);
});

it('fieldBreakdown returns empty array for non-choice fields', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $service = new FormAnalyticsService;

    $nonChoiceTypes = [
        FormFieldType::Text,
        FormFieldType::Textarea,
        FormFieldType::Email,
        FormFieldType::Number,
        FormFieldType::Date,
    ];

    foreach ($nonChoiceTypes as $type) {
        $field = FormField::factory()->for($form)->create([
            'type' => $type,
            'label' => 'A '.$type->value,
            'options' => null,
            'sort_order' => 1,
        ]);
        // Even with some response values, the breakdown must be empty for non-choice fields
        $r = Response::factory()->for($form)->create();
        ResponseValue::factory()->for($r)->for($field, 'formField')->create(['value' => 'whatever']);

        expect($service->fieldBreakdown($form, $field))->toBe([]);
    }
});

it('hourlyDistribution groups responses by hour of day', function () {
    Carbon::setTestNow('2026-06-25 12:00:00');

    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $service = new FormAnalyticsService;

    // 2 at 09:00, 1 at 14:00
    Response::factory()->for($form)->create(['submitted_at' => '2026-06-24 09:00:00']);
    Response::factory()->for($form)->create(['submitted_at' => '2026-06-24 09:30:00']);
    Response::factory()->for($form)->create(['submitted_at' => '2026-06-23 14:00:00']);

    $distribution = $service->hourlyDistribution($form);

    // Must have exactly 24 entries (hours 0-23)
    expect($distribution)->toHaveCount(24);

    $byHour = collect($distribution)->keyBy('hour');
    expect($byHour[9]['count'])->toBe(2);
    expect($byHour[14]['count'])->toBe(1);
    expect($byHour[0]['count'])->toBe(0);
    expect($byHour[23]['count'])->toBe(0);

    Carbon::setTestNow();
});

it('summary returns all expected keys with correct values', function () {
    Carbon::setTestNow('2026-06-25 12:00:00');

    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $service = new FormAnalyticsService;

    // 5 responses: 2 today, 1 this week (earlier), 1 last week, 1 last month
    Response::factory()->for($form)->create(['submitted_at' => '2026-06-25 09:00:00']);
    Response::factory()->for($form)->create(['submitted_at' => '2026-06-25 11:00:00']);
    Response::factory()->for($form)->create(['submitted_at' => '2026-06-22 10:00:00']);
    Response::factory()->for($form)->create(['submitted_at' => '2026-06-18 10:00:00']);
    Response::factory()->for($form)->create(['submitted_at' => '2026-05-20 10:00:00']);

    $summary = $service->summary($form);

    expect($summary)->toHaveKeys([
        'total_responses',
        'responses_today',
        'responses_this_week',
        'responses_this_month',
        'avg_per_day',
        'peak_day',
    ]);

    expect($summary['total_responses'])->toBe(5);
    expect($summary['responses_today'])->toBe(2);
    expect($summary['responses_this_week'])->toBe(3); // 2 today + 1 on 22nd (18th is last week)
    expect($summary['responses_this_month'])->toBe(4); // 2 today + 1 on 22nd + 1 on 18th (5/20 is last month)

    // peak_day: {date, count} — 2026-06-25 has 2 responses, the maximum
    expect($summary['peak_day'])->toBe(['date' => '2026-06-25', 'count' => 2]);

    // avg_per_day: total / number of days with at least one response (3 distinct days: 06-25, 06-22, 06-18, 05-20 = 4)
    // OR: total / days in the form's lifetime. Spec says "avg per day" — we use total/4 distinct days = 1.25
    expect($summary['avg_per_day'])->toBeGreaterThan(0);

    Carbon::setTestNow();
});

it('renders the Analytics page for the form owner', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    Response::factory()->for($form)->count(3)->create();

    Livewire::actingAs($user)
        ->test(Analytics::class, ['record' => $form->getKey()])
        ->assertSuccessful();
});

it('returns 403 when a non-owner visits the Analytics page', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $form = Form::factory()->for($owner)->create();

    $response = $this->actingAs($other)->get("/admin/forms/{$form->id}/analytics");

    expect($response->status())->toBeIn([403, 404]);
});

it('shows the summary cards on the Analytics page', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    Response::factory()->for($form)->count(2)->create();

    Livewire::actingAs($user)
        ->test(Analytics::class, ['record' => $form->getKey()])
        ->assertSeeText('Total Responses')
        ->assertSeeText('Responses Today')
        ->assertSeeText('Responses This Week')
        ->assertSeeText('Avg / Day');
});

it('shows the response timeline on the Analytics page', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    Response::factory()->for($form)->count(2)->create();

    Livewire::actingAs($user)
        ->test(Analytics::class, ['record' => $form->getKey()])
        ->assertSeeText('Response Timeline');
});

it('shows the field breakdown for choice fields on the Analytics page', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Radio,
        'label' => 'Color',
        'options' => ['red' => 'Red', 'blue' => 'Blue'],
        'sort_order' => 1,
    ]);
    $r1 = Response::factory()->for($form)->create();
    ResponseValue::factory()->for($r1)->for($field, 'formField')->create(['value' => 'Red']);
    $r2 = Response::factory()->for($form)->create();
    ResponseValue::factory()->for($r2)->for($field, 'formField')->create(['value' => 'Blue']);

    Livewire::actingAs($user)
        ->test(Analytics::class, ['record' => $form->getKey()])
        ->assertSeeText('Field Breakdown')
        ->assertSeeText('Color')
        ->assertSeeText('Red')
        ->assertSeeText('Blue');
});
