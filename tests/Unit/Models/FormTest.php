<?php

use App\Enums\FormStatus;
use App\Models\Form;
use App\Models\FormField;
use App\Models\User;
use Illuminate\Support\Str;

it('belongs to a user and is persisted with the owner id (Persisted with owner)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();

    expect($form->user)->toBeInstanceOf(User::class)
        ->and($form->user_id)->toBe($user->id);
});

it('rejects persistence when the title is missing (Titleless rejected)', function () {
    $form = new Form();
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
