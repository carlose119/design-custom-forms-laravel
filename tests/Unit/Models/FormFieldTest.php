<?php

use App\Enums\FormFieldType;
use App\Models\Form;
use App\Models\FormField;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\In;

it('belongs to a form and is persisted with the parent id (Persisted with parent)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create();

    expect($field->form)->toBeInstanceOf(Form::class)
        ->and($field->form_id)->toBe($form->id);
});

it('rejects persistence when the label is missing (Labelless rejected)', function () {
    $form = Form::factory()->create();
    $field = new FormField;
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

/*
|--------------------------------------------------------------------------
| V1.1 — Per-Field Validation Rules contract
|--------------------------------------------------------------------------
| Validates FormField::getValidationRules() returns the type base rule plus
| every applicable overlay key from the validation_rules JSON. The full
| required/nullable prefix is layered on top by PublicForm::rulesFor(); the
| model contract is responsible ONLY for the type base + overlays.
*/

it('returns the type base rule with no overlays when validation_rules is null (Null rules => type only)', function (FormFieldType $type, array $expectedBase) {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->make([
        'type' => $type,
        'options' => $type->hasOptions() ? ['a' => 'Alpha', 'b' => 'Bravo'] : null,
        'validation_rules' => null,
    ]);

    $rules = $field->getValidationRules();

    // For choice types the base is a Rule::in object, not a string.
    if ($type === FormFieldType::Select || $type === FormFieldType::Radio) {
        expect($rules)->toHaveCount(1);
        expect($rules[0])->toBeInstanceOf(In::class);
        $reflection = new ReflectionObject($rules[0]);
        $values = $reflection->getProperty('values');
        $values->setAccessible(true);
        expect($values->getValue($rules[0]))->toBe(['a', 'b']);

        return;
    }

    expect($rules)->toBe($expectedBase);
})->with([
    'text' => [FormFieldType::Text, ['string']],
    'textarea' => [FormFieldType::Textarea, ['string']],
    'email' => [FormFieldType::Email, ['email']],
    'number' => [FormFieldType::Number, ['numeric']],
    'date' => [FormFieldType::Date, ['date']],
    'select' => [FormFieldType::Select, ['in:a,b']],
    'radio' => [FormFieldType::Radio, ['in:a,b']],
    'checkbox' => [FormFieldType::Checkbox, ['array']],
]);

it('returns string + min/max + regex for a text field with length and pattern overlays (Text overlays)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->make([
        'type' => FormFieldType::Text,
        'validation_rules' => [
            'min_length' => 3,
            'max_length' => 100,
            'pattern' => '^[a-z]+$',
        ],
    ]);

    expect($field->getValidationRules())->toBe([
        'string',
        'min:3',
        'max:100',
        'regex:/^[a-z]+$/',
    ]);
});

it('returns email + regex for an email field with a pattern overlay (Email overlay)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->make([
        'type' => FormFieldType::Email,
        'validation_rules' => [
            'pattern' => '^[a-z]+@example\.com$',
        ],
    ]);

    expect($field->getValidationRules())->toBe([
        'email',
        'regex:/^[a-z]+@example\.com$/',
    ]);
});

it('returns numeric + min/max for a number field with range overlays (Number overlays)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->make([
        'type' => FormFieldType::Number,
        'validation_rules' => [
            'min_value' => 0,
            'max_value' => 100,
        ],
    ]);

    expect($field->getValidationRules())->toBe([
        'numeric',
        'min:0',
        'max:100',
    ]);
});

it('returns string + min_length for a textarea field with one overlay (Textarea partial overlay)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->make([
        'type' => FormFieldType::Textarea,
        'validation_rules' => [
            'min_length' => 10,
        ],
    ]);

    expect($field->getValidationRules())->toBe(['string', 'min:10']);
});

it('ignores inapplicable validation_rules keys for a select field (Select ignores stale keys)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->make([
        'type' => FormFieldType::Select,
        'options' => ['yes' => 'Yes', 'no' => 'No'],
        'validation_rules' => [
            'min_length' => 5,
            'max_length' => 50,
            'min_value' => 0,
            'max_value' => 100,
            'pattern' => '^[a-z]+$',
        ],
    ]);

    $rules = $field->getValidationRules();

    // Select base is Rule::in; the stale JSON keys must be ignored.
    expect($rules)->toHaveCount(1);
    expect($rules[0])->toBeInstanceOf(In::class);
    $reflection = new ReflectionObject($rules[0]);
    $values = $reflection->getProperty('values');
    $values->setAccessible(true);
    expect($values->getValue($rules[0]))->toBe(['yes', 'no']);
});

it('ignores stale length keys on a number field (Stale overlay keys ignored)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->make([
        'type' => FormFieldType::Number,
        'validation_rules' => [
            'min_length' => 99,
            'max_length' => 100,
            'min_value' => 0,
        ],
    ]);

    // Stale min_length/max_length from a prior text/textarea type must be ignored;
    // min_value must be enforced.
    expect($field->getValidationRules())->toBe(['numeric', 'min:0']);
});

it('ignores stale value keys on a text field (Stale value overlay keys ignored)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->make([
        'type' => FormFieldType::Text,
        'validation_rules' => [
            'min_value' => 0,
            'max_value' => 100,
            'min_length' => 3,
        ],
    ]);

    expect($field->getValidationRules())->toBe(['string', 'min:3']);
});

it('treats a missing options payload on a select field as an empty set (Select: empty options)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->make([
        'type' => FormFieldType::Select,
        'options' => null,
        'validation_rules' => null,
    ]);

    $rules = $field->getValidationRules();

    expect($rules)->toHaveCount(1);
    expect($rules[0])->toBeInstanceOf(In::class);
    $reflection = new ReflectionObject($rules[0]);
    $values = $reflection->getProperty('values');
    $values->setAccessible(true);
    expect($values->getValue($rules[0]))->toBe([]);
});
