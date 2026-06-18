<?php

use App\Enums\FormFieldType;
use App\Models\Form;
use App\Models\FormField;
use Illuminate\Support\Str;

it('belongs to a form and is persisted with the parent id (Persisted with parent)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create();

    expect($field->form)->toBeInstanceOf(Form::class)
        ->and($field->form_id)->toBe($form->id);
});

it('rejects persistence when the label is missing (Labelless rejected)', function () {
    $form = Form::factory()->create();
    $field = new FormField();
    $field->form_id = $form->id;
    $field->type = FormFieldType::Text;
    $field->label = null;

    $rejected = false;
    try {
        $field->save();
    } catch (Throwable) {
        $rejected = true;
    }

    expect($rejected)->toBeTrue();
});

it('casts the type to the FormFieldType enum', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create(['type' => FormFieldType::Select]);

    expect($field->type)->toBe(FormFieldType::Select)
        ->and($field->type)->toBeInstanceOf(FormFieldType::class);
});

it('casts options to an array', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Select,
        'options' => ['yes' => 'Yes', 'no' => 'No'],
    ]);

    expect($field->options)->toBeArray()->toBe(['yes' => 'Yes', 'no' => 'No']);
});

it('casts is_required to a boolean', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create(['is_required' => true]);

    expect($field->is_required)->toBeTrue()
        ->and(is_bool($field->is_required))->toBeTrue();
});

it('auto-generates a key from the label on create when no key is provided', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create(['label' => 'First Name', 'key' => null]);

    expect($field->key)->toBe(Str::slug('First Name'));
});

it('appends a random suffix to the key on form-scoped collision', function () {
    $form = Form::factory()->create();
    FormField::factory()->for($form)->create(['label' => 'Email', 'key' => 'email']);
    $collider = FormField::factory()->for($form)->create(['label' => 'Email', 'key' => null]);

    expect($collider->key)->not->toBe('email')
        ->and($collider->key)->toStartWith('email-');
});

it('preserves an explicitly provided key', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create(['label' => 'Custom', 'key' => 'custom_key']);

    expect($field->key)->toBe('custom_key');
});

it('allows each of the 8 MVP types to persist (Each creatable)', function (FormFieldType $type) {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create(['type' => $type]);

    expect($field->fresh()->type)->toBe($type);
})->with([
    FormFieldType::Text,
    FormFieldType::Textarea,
    FormFieldType::Email,
    FormFieldType::Number,
    FormFieldType::Radio,
    FormFieldType::Checkbox,
    FormFieldType::Select,
    FormFieldType::Date,
]);
