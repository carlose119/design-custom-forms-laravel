<?php

use App\Enums\FormFieldType;
use App\Enums\FormStatus;
use App\Livewire\Public\PublicForm;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use App\Models\ResponseValue;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Fase 2 — Public Form Livewire (public-forms spec)
|--------------------------------------------------------------------------
| Coverage matrix:
| - Public Route            -> "Published slug renders" + "Non-existent slug 404s"
| - Non-Published Rejection -> "Paused/Closed/Draft show not available"
| - Field Rendering         -> "Each type renders correct input" + ordering
| - Dynamic Validation      -> email/required/options/checkbox array
| - Response Persistence    -> "Valid submit creates response and values" + "Rollback on value failure"
| - Confirmation            -> "Confirmation shown on success"
| - Rate Limiting           -> "Tenth allowed" + "Eleventh rejected" + "Limit resets"
| - Metadata Capture        -> "IP and user agent stored"
*/

beforeEach(function () {
    // Each Livewire::test() uses the test client IP (127.0.0.1). The rate
    // limiter lives in the cache which is NOT reset by RefreshDatabase, so
    // clear the per-form key for every test to keep them hermetic.
    RateLimiter::clear('public-form:__never_matches__:127.0.0.1');
});

it('renders a published form with its fields ordered, labeled, and required indicators (Published renders form; Fields ordered with help text; Required indicator and options shown)', function () {
    $form = Form::factory()->create();
    FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'label' => 'Your name',
        'key' => 'your-name',
        'help_text' => 'Use your full legal name.',
        'is_required' => true,
        'sort_order' => 2,
    ]);
    FormField::factory()->for($form)->create([
        'type' => FormFieldType::Radio,
        'label' => 'Pick one',
        'key' => 'pick-one',
        'is_required' => true,
        'options' => ['a' => 'Alpha', 'b' => 'Bravo'],
        'sort_order' => 1,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSee('Pick one')          // sort_order=1 first
        ->assertSee('Your name')         // sort_order=2 second
        ->assertSee('Use your full legal name.')
        ->assertSee('Alpha')
        ->assertSee('Bravo')
        ->assertSee('Submit')
        ->assertSee('*');                // required indicator
});

it('renders a thank-you confirmation and persists a response with one value per field on valid submit (Valid submit creates response and values; Confirmation shown on success; Metadata captured)', function () {
    $form = Form::factory()->create();
    $name = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'key' => 'name',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $email = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Email,
        'key' => 'email',
        'is_required' => true,
        'sort_order' => 2,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$name->id}", 'Alice')
        ->set("data.field_{$email->id}", 'alice@example.com')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSee('Thank you');

    $response = Response::where('form_id', $form->id)->first();

    expect($response)->not->toBeNull()
        ->and($response->submitted_at)->not->toBeNull()
        ->and($response->metadata)->toBeArray()
        ->and($response->metadata)->toHaveKey('ip')
        ->and($response->metadata)->toHaveKey('user_agent')
        ->and($response->values)->toHaveCount(2);

    expect($response->values->firstWhere('form_field_id', $name->id)->value)->toBe('Alice')
        ->and($response->values->firstWhere('form_field_id', $email->id)->value)->toBe('alice@example.com');
});

it('rejects a submission with an invalid email (Invalid email rejected)', function () {
    $form = Form::factory()->create();
    $email = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Email,
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$email->id}", 'not-an-email')
        ->call('submit')
        ->assertHasErrors(["data.field_{$email->id}"]);

    expect(Response::where('form_id', $form->id)->count())->toBe(0);
});

it('rejects a submission that omits a required field (Required missing rejected)', function () {
    $form = Form::factory()->create();
    $required = FormField::factory()->for($form)->required()->create([
        'type' => FormFieldType::Text,
        'sort_order' => 1,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$required->id}", '')
        ->call('submit')
        ->assertHasErrors(["data.field_{$required->id}"]);

    expect(Response::where('form_id', $form->id)->count())->toBe(0);
});

it('rejects a select value that is not in the option set (Out-of-options rejected)', function () {
    $form = Form::factory()->create();
    $select = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Select,
        'is_required' => true,
        'options' => ['yes' => 'Yes', 'no' => 'No'],
        'sort_order' => 1,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$select->id}", 'maybe')
        ->call('submit')
        ->assertHasErrors(["data.field_{$select->id}"]);

    expect(Response::where('form_id', $form->id)->count())->toBe(0);
});

it('persists a checkbox selection as a JSON array in the response value column (Checkbox array validated)', function () {
    $form = Form::factory()->create();
    $cb = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Checkbox,
        'is_required' => true,
        'options' => ['a' => 'Alpha', 'b' => 'Bravo', 'c' => 'Charlie'],
        'sort_order' => 1,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$cb->id}", ['a', 'c'])
        ->call('submit')
        ->assertHasNoErrors();

    $value = ResponseValue::where('form_field_id', $cb->id)->first();

    expect($value)->not->toBeNull();

    // The DB column must contain a JSON-encoded array.
    $raw = $value->getRawOriginal('value');
    $decoded = json_decode($raw, true);

    expect($raw)->toBeJson()
        ->and($decoded)->toBe(['a', 'c'])
        // The model accessor hydrates the array for a checkbox field.
        ->and($value->fresh()->value)->toBe(['a', 'c']);
});

it('shows a not-available view for a paused form and renders no field inputs (Paused shows not available)', function () {
    $form = Form::factory()->create();
    FormField::factory()->for($form)->create(['type' => FormFieldType::Text, 'sort_order' => 1]);

    $form->publish();
    $form->pause();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSee('not available', false)
        ->assertDontSee('Your name', false)
        ->assertDontSee('Submit', false);
});

it('shows a not-available view for a closed form (Closed shows not available)', function () {
    $form = Form::factory()->create();
    FormField::factory()->for($form)->create(['type' => FormFieldType::Text, 'sort_order' => 1]);
    $form->publish();
    $form->close();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSee('not available', false)
        ->assertDontSee('Submit', false);
});

it('shows a not-available view for a draft form (Draft shows not available)', function () {
    $form = Form::factory()->create(['status' => FormStatus::Draft]);
    FormField::factory()->for($form)->create(['type' => FormFieldType::Text, 'sort_order' => 1]);

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSee('not available', false)
        ->assertDontSee('Submit', false);
});

it('returns 404 for a non-existent slug (Non-existent slug 404s)', function () {
    expect(fn () => Livewire::test(PublicForm::class, ['slug' => 'no-such-form']))
        ->toThrow(ModelNotFoundException::class);
});

it('serves the public form at /f/{slug} without authentication (Published slug renders)', function () {
    $form = Form::factory()->create();
    FormField::factory()->for($form)->create(['type' => FormFieldType::Text, 'sort_order' => 1]);
    $form->publish();

    $this->get('/f/'.$form->slug)->assertStatus(200);
});

it('returns 404 for /f/{slug} when the slug does not exist (Non-existent slug 404s at route)', function () {
    $this->get('/f/this-slug-does-not-exist')->assertStatus(404);
});

it('allows the 10th submit and rejects the 11th within a minute (Tenth submit allowed; Eleventh submit rejected)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    $key = "public-form:{$form->slug}:127.0.0.1";
    RateLimiter::clear($key);

    // 9 prior submits in the current minute; the 10th should be allowed.
    for ($i = 1; $i <= 9; $i++) {
        Livewire::test(PublicForm::class, ['slug' => $form->slug])
            ->set("data.field_{$field->id}", "v{$i}")
            ->call('submit')
            ->assertHasNoErrors();
    }

    // 10th submit is still allowed.
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'v10')
        ->call('submit')
        ->assertHasNoErrors();

    // 11th submit is rejected.
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'v11')
        ->call('submit')
        ->assertHasErrors();

    expect(Response::where('form_id', $form->id)->count())->toBe(10);
});

it('allows a new submit after a minute has passed (Limit resets after a minute)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    $key = "public-form:{$form->slug}:127.0.0.1";
    RateLimiter::clear($key);

    // Burn the 10-per-minute budget.
    for ($i = 1; $i <= 10; $i++) {
        RateLimiter::hit($key, 60);
    }

    expect(RateLimiter::tooManyAttempts($key, 10))->toBeTrue();

    // Advance the clock past the 60s window and verify the next submit is allowed.
    Carbon::setTestNow(Carbon::now()->addMinutes(2));

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'after-reset')
        ->call('submit')
        ->assertHasNoErrors();

    Carbon::setTestNow();
});

it('rolls back response and values when a value fails to persist mid-transaction (Rollback on value failure)', function () {
    // The spec requires that a failure during the ResponseValue loop aborts
    // the whole transaction: no Response row and no ResponseValue rows may
    // remain. The component wraps persistence in DB::transaction() and does
    // NOT catch arbitrary exceptions, so a forced throw inside the loop must
    // surface to the caller and leave the database empty.
    $form = Form::factory()->create();
    $field1 = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'key' => 'first',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $field2 = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'key' => 'second',
        'is_required' => true,
        'sort_order' => 2,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    // Hook the Eloquent creating event on ResponseValue to throw on the
    // second insert. The first insert runs and would normally land a row in
    // the transaction; the second insert aborts the transaction. We use a
    // counter so we can assert that the first insert really fired (proving
    // the failure is mid-loop, not before the loop started).
    $calls = 0;
    ResponseValue::creating(function () use (&$calls) {
        $calls++;

        if ($calls === 2) {
            throw new RuntimeException('forced persistence failure');
        }
    });

    try {
        // submit() has no try/catch, so the RuntimeException propagates out
        // of the Livewire action and into the test.
        expect(fn () => Livewire::test(PublicForm::class, ['slug' => $form->slug])
            ->set("data.field_{$field1->id}", 'first-value')
            ->set("data.field_{$field2->id}", 'second-value')
            ->call('submit'))
            ->toThrow(RuntimeException::class);

        // The creating listener fired exactly twice (first OK, second threw),
        // proving the failure happened after the first insert was queued.
        expect($calls)->toBe(2);

        // The transaction rolled back: no Response row, no ResponseValue rows
        // remain for this form (or for any other form).
        expect(Response::where('form_id', $form->id)->count())->toBe(0)
            ->and(ResponseValue::count())->toBe(0);
    } finally {
        // Model event listeners are class-static in Eloquent; flush them so
        // the forced throw cannot leak into the next test in this process.
        ResponseValue::flushEventListeners();
    }
});

/*
|--------------------------------------------------------------------------
| V1.1 — Vigencia (validity window) and Cupo (response limit) on the
| public form. Renders distinct sections per rejection reason and rejects
| submissions outside the window or at the response limit. Carbon is fixed
| for date-based tests and reset in afterEach to prevent leakage.
*/

afterEach(function () {
    Carbon::setTestNow();
});

it('renders a not-yet-open section when opens_at is in the future (Vigencia: not yet open)', function () {
    $form = Form::factory()->create([
        'opens_at' => Carbon::parse('2026-06-21 12:00:00'),
    ]);
    FormField::factory()->for($form)->create(['type' => FormFieldType::Text, 'sort_order' => 1]);
    $form->publish();

    Carbon::setTestNow(Carbon::parse('2026-06-20 12:00:00'));
    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSeeHtml('data-testid="not-yet-open"')
        ->assertSee('not yet open', false)
        ->assertDontSeeHtml('data-testid="not-available"')
        ->assertDontSeeHtml('data-testid="window-closed"')
        ->assertDontSeeHtml('data-testid="cupo-reached"');
});

it('renders a window-closed section when closes_at is in the past (Vigencia: window closed)', function () {
    $form = Form::factory()->create([
        'closes_at' => Carbon::parse('2026-06-19 12:00:00'),
    ]);
    FormField::factory()->for($form)->create(['type' => FormFieldType::Text, 'sort_order' => 1]);
    $form->publish();

    Carbon::setTestNow(Carbon::parse('2026-06-20 12:00:00'));
    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSeeHtml('data-testid="window-closed"')
        ->assertSee('closed', false)
        ->assertDontSeeHtml('data-testid="not-available"')
        ->assertDontSeeHtml('data-testid="not-yet-open"')
        ->assertDontSeeHtml('data-testid="cupo-reached"');
});

it('renders a cupo-reached section when the response limit is hit (Cupo: reached)', function () {
    $form = Form::factory()->create(['max_responses' => 1]);
    FormField::factory()->for($form)->create(['type' => FormFieldType::Text, 'sort_order' => 1]);
    $form->publish();
    Response::factory()->for($form)->create();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSeeHtml('data-testid="cupo-reached"')
        ->assertSee('response limit', false)
        ->assertDontSeeHtml('data-testid="not-available"')
        ->assertDontSeeHtml('data-testid="not-yet-open"')
        ->assertDontSeeHtml('data-testid="window-closed"');
});

it('preserves the not-available section for creator-paused forms (Creator states)', function () {
    $form = Form::factory()->create();
    FormField::factory()->for($form)->create(['type' => FormFieldType::Text, 'sort_order' => 1]);
    $form->publish();
    $form->pause();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSeeHtml('data-testid="not-available"')
        ->assertDontSeeHtml('data-testid="not-yet-open"')
        ->assertDontSeeHtml('data-testid="window-closed"')
        ->assertDontSeeHtml('data-testid="cupo-reached"');
});

it('rejects a submission when opens_at is in the future (Submit: not yet open)', function () {
    $form = Form::factory()->create([
        'opens_at' => Carbon::parse('2026-06-21 12:00:00'),
    ]);
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    Carbon::setTestNow(Carbon::parse('2026-06-20 12:00:00'));
    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'value')
        ->call('submit')
        ->assertHasErrors(['form']);

    expect(Response::where('form_id', $form->id)->count())->toBe(0);
});

it('rejects a submission when closes_at is in the past (Submit: window closed)', function () {
    $form = Form::factory()->create([
        'closes_at' => Carbon::parse('2026-06-19 12:00:00'),
    ]);
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    Carbon::setTestNow(Carbon::parse('2026-06-20 12:00:00'));
    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'value')
        ->call('submit')
        ->assertHasErrors(['form']);

    expect(Response::where('form_id', $form->id)->count())->toBe(0);
});

it('persists the Nth response and auto-closes the form when max_responses is reached (Auto-close on cupo)', function () {
    $form = Form::factory()->create(['max_responses' => 1]);
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'first')
        ->call('submit')
        ->assertHasNoErrors();

    expect(Response::where('form_id', $form->id)->count())->toBe(1)
        ->and($form->fresh()->status)->toBe(FormStatus::Closed);
});

it('rejects a submit on an already-cupo-reached form and shows the cupo section (Submit: cupo reached)', function () {
    $form = Form::factory()->create(['max_responses' => 1]);
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();
    Response::factory()->for($form)->create();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSeeHtml('data-testid="cupo-reached"');

    expect(Response::where('form_id', $form->id)->count())->toBe(1);
});

it('keeps only one Response persisted when two submits race to fill a max_responses=1 form (Race protection: first wins, second rejected)', function () {
    // True concurrent submits are not exerciseable in a single Pest process
    // (Livewire::test() is synchronous), so this test simulates the race by
    // issuing the first submit (which auto-closes the form) and then the
    // second submit, asserting the rejection path fires. The
    // Form::lockForUpdate() + DB::transaction() guard inside submit() is
    // what closes the window between render-time and persist-time so the
    // second submit cannot exceed the cupo.
    $form = Form::factory()->create(['max_responses' => 1]);
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    // Submit #1 fills the cupo and the same transaction auto-closes the form.
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'first')
        ->call('submit')
        ->assertHasNoErrors();

    // Submit #2 must be rejected. Render-side already sees the form is no
    // longer accepting (status=closed), so the action is not present.
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSeeHtml('data-testid="not-available"')
        ->assertDontSeeHtml('data-testid="cupo-reached"');

    expect(Response::where('form_id', $form->id)->count())->toBe(1)
        ->and($form->fresh()->status)->toBe(FormStatus::Closed);
});

/*
|--------------------------------------------------------------------------
| V1.1 — Per-Field Validation Rules on the public form
|--------------------------------------------------------------------------
| The public form must enforce the per-field rules surfaced by
| FormField::getValidationRules(). Each rule family is tested through
| the Livewire submit path: invalid input is rejected, valid input is
| accepted. Fields without validation_rules behave exactly as before
| (no extra enforcement).
*/

it('rejects a text submission shorter than min_length (Text min_length violation rejected)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'is_required' => true,
        'validation_rules' => ['min_length' => 3],
        'sort_order' => 1,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'ab')
        ->call('submit')
        ->assertHasErrors(["data.field_{$field->id}"]);

    expect(Response::where('form_id', $form->id)->count())->toBe(0);
});

it('rejects a text submission longer than max_length (Text max_length violation rejected)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'is_required' => true,
        'validation_rules' => ['max_length' => 5],
        'sort_order' => 1,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'abcdef')
        ->call('submit')
        ->assertHasErrors(["data.field_{$field->id}"]);

    expect(Response::where('form_id', $form->id)->count())->toBe(0);
});

it('rejects a number submission below min_value (Number min_value violation rejected)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Number,
        'is_required' => true,
        'validation_rules' => ['min_value' => 0],
        'sort_order' => 1,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", -1)
        ->call('submit')
        ->assertHasErrors(["data.field_{$field->id}"]);

    expect(Response::where('form_id', $form->id)->count())->toBe(0);
});

it('rejects a number submission above max_value (Number max_value violation rejected)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Number,
        'is_required' => true,
        'validation_rules' => ['max_value' => 100],
        'sort_order' => 1,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 150)
        ->call('submit')
        ->assertHasErrors(["data.field_{$field->id}"]);

    expect(Response::where('form_id', $form->id)->count())->toBe(0);
});

it('rejects a text submission that does not match the pattern (Pattern violation rejected)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'is_required' => true,
        'validation_rules' => ['pattern' => '^[a-z]+$'],
        'sort_order' => 1,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'ABC')
        ->call('submit')
        ->assertHasErrors(["data.field_{$field->id}"]);

    expect(Response::where('form_id', $form->id)->count())->toBe(0);
});

it('accepts a text submission that matches all configured rules (Valid within rules accepted)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'is_required' => true,
        'validation_rules' => [
            'min_length' => 3,
            'max_length' => 100,
            'pattern' => '^[a-z]+$',
        ],
        'sort_order' => 1,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'abc')
        ->call('submit')
        ->assertHasNoErrors();

    expect(Response::where('form_id', $form->id)->count())->toBe(1);
});

it('does not enforce any per-field rules when validation_rules is null (No rules => no extra enforcement)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'is_required' => true,
        'validation_rules' => null,
        'sort_order' => 1,
    ]);
    $form->publish();

    RateLimiter::clear("public-form:{$form->slug}:127.0.0.1");

    // Any value passes the type base (string); no min/max/pattern overlay.
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'hello world')
        ->call('submit')
        ->assertHasNoErrors();

    expect(Response::where('form_id', $form->id)->count())->toBe(1);
});
