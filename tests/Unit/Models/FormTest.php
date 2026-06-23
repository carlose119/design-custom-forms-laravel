<?php

use App\Enums\FormStatus;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use App\Models\User;
use Illuminate\Support\Carbon;

it('belongs to a user and is persisted with the owner id (Persisted with owner)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();

    expect($form->user)->toBeInstanceOf(User::class)
        ->and($form->user_id)->toBe($user->id);
});

it('rejects persistence when the title is missing (Titleless rejected)', function () {
    $form = new Form;
    $form->user_id = User::factory()->create()->id;
    $form->title = null;

    $rejected = false;
    try {
        $form->save();
    } catch (Throwable) {
        $rejected = true;
    }

    expect($rejected)->toBeTrue();
});

it('auto-generates a 20-char random slug on create (Auto-generated)', function () {
    $form = Form::factory()->create();

    expect($form->slug)
        ->not->toBeEmpty()
        ->toHaveLength(20)
        ->toMatch('/^[A-Za-z0-9]{20}$/');
});

it('retries slug generation on collision until unique (Collision retried)', function () {
    $first = Form::factory()->create();
    $collider = Form::factory()->for($first->user)->create();

    expect($collider->slug)->not->toBe($first->slug)
        ->and(Form::where('slug', $collider->slug)->count())->toBe(1);
});

it('defaults the status to draft on create (Defaults to draft)', function () {
    $form = Form::factory()->create();

    expect($form->status)->toBe(FormStatus::Draft);
});

it('casts the status to the FormStatus enum', function () {
    $form = Form::factory()->create(['status' => FormStatus::Published]);

    expect($form->status)->toBe(FormStatus::Published)
        ->and($form->status)->toBeInstanceOf(FormStatus::class);
});

it('casts validation_rules to an array', function () {
    $form = Form::factory()->create(['validation_rules' => ['required', 'max:255']]);

    expect($form->validation_rules)->toBeArray()->toBe(['required', 'max:255']);
});

it('has many fields ordered by sort_order (Field Ordering)', function () {
    $form = Form::factory()->create();
    $second = FormField::factory()->for($form)->create(['sort_order' => 2, 'label' => 'B']);
    $first = FormField::factory()->for($form)->create(['sort_order' => 1, 'label' => 'A']);

    $ordered = $form->fields;

    expect($ordered)->toHaveCount(2)
        ->and($ordered->first()->is($first))->toBeTrue()
        ->and($ordered->last()->is($second))->toBeTrue();
});

it('duplicates a form with a fresh slug, draft status and matching fields (Copy with new slug; Fields match)', function () {
    $original = Form::factory()->create();
    FormField::factory()->for($original)->create(['label' => 'Name', 'sort_order' => 1]);
    FormField::factory()->for($original)->create(['label' => 'Email', 'sort_order' => 2]);

    $copy = $original->duplicate();

    expect($copy->id)->not->toBe($original->id)
        ->and($copy->slug)->not->toBe($original->slug)
        ->and($copy->slug)->toHaveLength(20)
        ->and($copy->status)->toBe(FormStatus::Draft)
        ->and($copy->fields)->toHaveCount(2)
        ->and($copy->fields->pluck('label')->sort()->values()->all())->toBe(['Email', 'Name'])
        ->and($original->fresh()->fields)->toHaveCount(2);
});

it('factory produces a persistable form', function () {
    $form = Form::factory()->create();

    expect($form->exists)->toBeTrue()
        ->and(Form::find($form->id))->not->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Fase 2 — Status lifecycle transitions and guard rails
|--------------------------------------------------------------------------
*/

it('publishes a draft form with at least one field (Publish available with field guard)', function () {
    $form = Form::factory()->create();
    FormField::factory()->for($form)->create();

    $form->publish();

    expect($form->fresh()->status)->toBe(FormStatus::Published);
});

it('rejects publishing a draft form with zero fields and keeps it draft (Publish rejected with zero fields)', function () {
    $form = Form::factory()->create();

    expect(fn () => $form->publish())->toThrow(RuntimeException::class)
        ->and($form->fresh()->status)->toBe(FormStatus::Draft);
});

it('pauses a published form and re-publishes it (Pause and re-publish)', function () {
    $form = Form::factory()->create();
    FormField::factory()->for($form)->create();
    $form->publish();

    $form->pause();
    expect($form->fresh()->status)->toBe(FormStatus::Paused);

    $form->publish();
    expect($form->fresh()->status)->toBe(FormStatus::Published);
});

it('closes a published form and re-opens it via publish (Close and re-open)', function () {
    $form = Form::factory()->create();
    FormField::factory()->for($form)->create();
    $form->publish();

    $form->close();
    expect($form->fresh()->status)->toBe(FormStatus::Closed);

    $form->publish();
    expect($form->fresh()->status)->toBe(FormStatus::Published);
});

it('rejects pausing or closing a draft form directly (Invalid transition rejected)', function () {
    $form = Form::factory()->create();

    expect(fn () => $form->pause())->toThrow(RuntimeException::class)
        ->and(fn () => $form->close())->toThrow(RuntimeException::class)
        ->and($form->fresh()->status)->toBe(FormStatus::Draft);
});

it('rejects the no-op publish transition on an already published form (No-op transition rejected)', function () {
    $form = Form::factory()->create();
    FormField::factory()->for($form)->create();
    $form->publish();

    expect(fn () => $form->publish())->toThrow(RuntimeException::class)
        ->and($form->fresh()->status)->toBe(FormStatus::Published);
});

it('reports the canTransitionTo matrix correctly', function (FormStatus $from, FormStatus $to, bool $allowed) {
    $form = Form::factory()->create();
    $form->status = $from;
    $form->save();

    expect($form->canTransitionTo($to))->toBe($allowed);
})->with([
    'draft to published' => [FormStatus::Draft, FormStatus::Published, true],
    'published to paused' => [FormStatus::Published, FormStatus::Paused, true],
    'paused to published' => [FormStatus::Paused, FormStatus::Published, true],
    'published to closed' => [FormStatus::Published, FormStatus::Closed, true],
    'closed to published' => [FormStatus::Closed, FormStatus::Published, true],
    'draft to paused' => [FormStatus::Draft, FormStatus::Paused, false],
    'draft to closed' => [FormStatus::Draft, FormStatus::Closed, false],
    'published to published' => [FormStatus::Published, FormStatus::Published, false],
    'paused to paused' => [FormStatus::Paused, FormStatus::Paused, false],
    'paused to closed' => [FormStatus::Paused, FormStatus::Closed, false],
    'closed to paused' => [FormStatus::Closed, FormStatus::Paused, false],
    'closed to closed' => [FormStatus::Closed, FormStatus::Closed, false],
]);

it('scopes published forms', function () {
    $draft = Form::factory()->create();
    $published = Form::factory()->create();
    FormField::factory()->for($published)->create();
    $published->publish();

    $scoped = Form::published()->get();

    expect($scoped)->toHaveCount(1)
        ->and($scoped->first()->is($published))->toBeTrue()
        ->and($scoped->contains($draft->id))->toBeFalse();
});

it('has many responses', function () {
    $form = Form::factory()->create();
    Response::factory()->for($form)->create();
    Response::factory()->for($form)->create();

    expect($form->fresh()->responses)->toHaveCount(2)
        ->and($form->fresh()->responses->every(fn ($r) => $r instanceof Response))->toBeTrue();
});

it('auto-pauses a published form when its last field is deleted (Auto-pause on last field delete)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create();
    $form->publish();

    $field->delete();

    expect($form->fresh()->status)->toBe(FormStatus::Paused);
});

it('does not auto-pause a draft form when its last field is deleted', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create();

    $field->delete();

    expect($form->fresh()->status)->toBe(FormStatus::Draft);
});

it('keeps a published form published when a non-last field is deleted', function () {
    $form = Form::factory()->create();
    $keep = FormField::factory()->for($form)->create();
    $drop = FormField::factory()->for($form)->create();
    $form->publish();

    $drop->delete();

    expect($form->fresh()->status)->toBe(FormStatus::Published)
        ->and($form->fresh()->fields->first()->is($keep))->toBeTrue();
});

/*
|--------------------------------------------------------------------------
| V1.1 — Validity window (vigencia) and cupo (response limit) pure methods
|--------------------------------------------------------------------------
| The model is the single source of truth for these decisions; the public
| Livewire component and the admin resource only ask the model. Tests use
| Carbon::setTestNow() so wall-clock time is deterministic, and reset in
| tearDown to prevent leakage between tests.
*/

afterEach(function () {
    Carbon::setTestNow();
});

it('reports validityState per opens_at/closes_at combination (Vigencia state matrix)', function (
    ?Carbon $opensAt,
    ?Carbon $closesAt,
    string $expected,
) {
    Carbon::setTestNow(Carbon::parse('2026-06-20 12:00:00'));

    $form = Form::factory()->create([
        'opens_at' => $opensAt,
        'closes_at' => $closesAt,
    ]);

    expect($form->fresh()->validityState())->toBe($expected);
})->with([
    'no dates (null/null) → open' => [null, null, 'open'],
    'opens_at in the future → not_yet_open' => [
        Carbon::parse('2026-06-21 12:00:00'),
        null,
        'not_yet_open',
    ],
    'closes_at in the past → window_closed' => [
        null,
        Carbon::parse('2026-06-19 12:00:00'),
        'window_closed',
    ],
    'within window (past opens, future closes) → open' => [
        Carbon::parse('2026-06-19 12:00:00'),
        Carbon::parse('2026-06-21 12:00:00'),
        'open',
    ],
    'only opens_at in the past → open' => [
        Carbon::parse('2026-06-19 12:00:00'),
        null,
        'open',
    ],
    'only closes_at in the future → open' => [
        null,
        Carbon::parse('2026-06-21 12:00:00'),
        'open',
    ],
    'opens_at exactly at now → open (boundary, gt/lt are strict)' => [
        Carbon::parse('2026-06-20 12:00:00'),
        null,
        'open',
    ],
    'closes_at exactly at now → open (boundary, gt/lt are strict)' => [
        null,
        Carbon::parse('2026-06-20 12:00:00'),
        'open',
    ],
]);

it('reports hasReachedCupo per max_responses / response count combination (Cupo matrix)', function (
    ?int $maxResponses,
    int $existingResponseCount,
    bool $expected,
) {
    $form = Form::factory()->create(['max_responses' => $maxResponses]);

    if ($existingResponseCount > 0) {
        Response::factory()->for($form)->count($existingResponseCount)->create();
    }

    expect($form->fresh()->hasReachedCupo())->toBe($expected);
})->with([
    'null max_responses, 0 responses → not reached' => [null, 0, false],
    'null max_responses, 5 responses → not reached' => [null, 5, false],
    'max=0, 0 responses → reached (degenerate)' => [0, 0, true],
    'max=5, 3 responses → not reached' => [5, 3, false],
    'max=5, 5 responses → reached (boundary)' => [5, 5, true],
    'max=5, 6 responses → reached' => [5, 6, true],
]);

it('reports isOpenForSubmission only when status=published AND window=open AND cupo not reached', function (
    FormStatus $status,
    ?Carbon $opensAt,
    ?Carbon $closesAt,
    ?int $maxResponses,
    int $existingResponseCount,
    bool $expected,
) {
    Carbon::setTestNow(Carbon::parse('2026-06-20 12:00:00'));

    $form = Form::factory()->create([
        'status' => $status,
        'opens_at' => $opensAt,
        'closes_at' => $closesAt,
        'max_responses' => $maxResponses,
    ]);

    if ($existingResponseCount > 0) {
        Response::factory()->for($form)->count($existingResponseCount)->create();
    }

    expect($form->fresh()->isOpenForSubmission())->toBe($expected);
})->with([
    'published, no window, no cupo, 0 responses → open' => [
        FormStatus::Published, null, null, null, 0, true,
    ],
    'draft, no window, no cupo → not open' => [
        FormStatus::Draft, null, null, null, 0, false,
    ],
    'paused, no window, no cupo → not open' => [
        FormStatus::Paused, null, null, null, 0, false,
    ],
    'closed, no window, no cupo → not open' => [
        FormStatus::Closed, null, null, null, 0, false,
    ],
    'published, opens_at in future → not open' => [
        FormStatus::Published,
        Carbon::parse('2026-06-21 12:00:00'),
        null,
        null,
        0,
        false,
    ],
    'published, closes_at in past → not open' => [
        FormStatus::Published,
        null,
        Carbon::parse('2026-06-19 12:00:00'),
        null,
        0,
        false,
    ],
    'published, open window, max=5, 5 responses (cupo reached) → not open' => [
        FormStatus::Published,
        Carbon::parse('2026-06-19 12:00:00'),
        Carbon::parse('2026-06-21 12:00:00'),
        5,
        5,
        false,
    ],
    'published, open window, max=5, 4 responses → open' => [
        FormStatus::Published,
        Carbon::parse('2026-06-19 12:00:00'),
        Carbon::parse('2026-06-21 12:00:00'),
        5,
        4,
        true,
    ],
    'published, open window, max=null, 100 responses → open' => [
        FormStatus::Published,
        Carbon::parse('2026-06-19 12:00:00'),
        Carbon::parse('2026-06-21 12:00:00'),
        null,
        100,
        true,
    ],
    'draft with open window → not open (status dominates)' => [
        FormStatus::Draft,
        Carbon::parse('2026-06-19 12:00:00'),
        Carbon::parse('2026-06-21 12:00:00'),
        null,
        0,
        false,
    ],
]);
