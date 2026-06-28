<?php

use App\Filament\Resources\FormResource\Pages\CreateForm;
use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Models\Form;
use App\Models\FormField;
use App\Models\User;
use Livewire\Livewire;

it('adds a field through the repeater and persists it on save (Add)', function () {
    $creator = User::factory()->create();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'With fields',
            'fields' => [
                ['type' => 'text', 'label' => 'First name', 'is_required' => true],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $form = Form::where('title', 'With fields')->first();

    expect($form->fields)->toHaveCount(1)
        ->and($form->fields->first()->label)->toBe('First name');
});

it('persists the repeater order via sort_order (Reorder)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();
    $first = FormField::factory()->for($form)->create(['label' => 'A', 'type' => 'text', 'sort_order' => 1]);
    $second = FormField::factory()->for($form)->create(['label' => 'B', 'type' => 'text', 'sort_order' => 2]);

    $fieldData = fn (FormField $field): array => [
        'type' => $field->type->value,
        'label' => $field->label,
        'key' => $field->key,
        'help_text' => $field->help_text,
        'is_required' => $field->is_required,
        'options' => $field->options,
    ];

    // Reorder so B precedes A by replacing the whole repeater state, preserving
    // each field's existing data so only sort_order is reassigned on save.
    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->set('data.title', $form->title)
        ->set('data.fields', [
            'record-'.$second->id => $fieldData($second),
            'record-'.$first->id => $fieldData($first),
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $ordered = $form->fresh()->fields;

    expect($ordered->first()->label)->toBe('B')
        ->and($ordered->last()->label)->toBe('A')
        ->and($ordered->first()->sort_order)->toBeLessThan($ordered->last()->sort_order)
        ->and($ordered->pluck('id')->all())->toBe([$second->id, $first->id]);
});

it('edits an existing field inline and persists the change (Edit inline)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();
    $field = FormField::factory()->for($form)->create(['label' => 'Old', 'type' => 'text', 'sort_order' => 1]);

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->fillForm([
            'title' => $form->title,
            'fields' => [
                'record-'.$field->id => ['type' => 'text', 'label' => 'New', 'is_required' => true],
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($form->fresh()->fields->first()->label)->toBe('New')
        ->and($form->fresh()->fields->first()->id)->toBe($field->id);
});

it('deletes a field by removing it from the repeater (Delete)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();
    $keep = FormField::factory()->for($form)->create(['label' => 'Keep', 'type' => 'text', 'sort_order' => 1]);
    $drop = FormField::factory()->for($form)->create(['label' => 'Drop', 'type' => 'text', 'sort_order' => 2]);

    $keepData = [
        'type' => $keep->type->value,
        'label' => $keep->label,
        'key' => $keep->key,
        'help_text' => $keep->help_text,
        'is_required' => $keep->is_required,
        'options' => $keep->options,
    ];

    // Replace the repeater state with only the kept field (full data preserved)
    // so the omitted field is removed on save.
    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->set('data.title', $form->title)
        ->set('data.fields', [
            'record-'.$keep->id => $keepData,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($form->fresh()->fields)->toHaveCount(1)
        ->and(FormField::find($drop->id))->toBeNull()
        ->and($form->fresh()->fields->first()->id)->toBe($keep->id);
});

it('shows the options editor for a choice field (Always visible in repeater)', function () {
    $creator = User::factory()->create();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'Options visible',
            'fields' => [
                ['type' => 'select', 'label' => 'Pick one', 'is_required' => false],
            ],
        ])
        ->assertFormFieldVisible('fields.0.options');
});

it('shows the options editor for non-choice fields (Always visible in repeater)', function () {
    $creator = User::factory()->create();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'Options visible for text too',
            'fields' => [
                ['type' => 'text', 'label' => 'Plain', 'is_required' => false],
            ],
        ])
        ->assertFormFieldVisible('fields.0.options');
});

/*
|--------------------------------------------------------------------------
| V1.1 — Validation rules UI in the field builder repeater
|--------------------------------------------------------------------------
| The repeater shows the per-type validation rule inputs:
| - text/textarea/email: min_length, max_length, pattern
| - number: min_value, max_value
| - select/radio/checkbox/date: no validation inputs
|
| Pattern input rejects non-compiling regex and length > 255.
*/

it('shows length and pattern inputs for a text field (Validation: visible for text)', function () {
    $creator = User::factory()->create();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'Text validation visible',
            'fields' => [
                ['type' => 'text', 'label' => 'Plain', 'is_required' => false],
            ],
        ])
        ->assertFormFieldVisible('fields.0.validation_rules.min_length')
        ->assertFormFieldVisible('fields.0.validation_rules.max_length')
        ->assertFormFieldVisible('fields.0.validation_rules.pattern');
});

it('shows length and pattern inputs for a textarea field (Validation: visible for textarea)', function () {
    $creator = User::factory()->create();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'Textarea validation visible',
            'fields' => [
                ['type' => 'textarea', 'label' => 'Notes', 'is_required' => false],
            ],
        ])
        ->assertFormFieldVisible('fields.0.validation_rules.min_length')
        ->assertFormFieldVisible('fields.0.validation_rules.max_length')
        ->assertFormFieldVisible('fields.0.validation_rules.pattern');
});

it('shows length and pattern inputs for an email field (Validation: visible for email)', function () {
    $creator = User::factory()->create();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'Email validation visible',
            'fields' => [
                ['type' => 'email', 'label' => 'Mail', 'is_required' => false],
            ],
        ])
        ->assertFormFieldVisible('fields.0.validation_rules.min_length')
        ->assertFormFieldVisible('fields.0.validation_rules.max_length')
        ->assertFormFieldVisible('fields.0.validation_rules.pattern');
});

it('shows min/max value inputs for a number field (Validation: visible for number)', function () {
    $creator = User::factory()->create();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'Number validation visible',
            'fields' => [
                ['type' => 'number', 'label' => 'Age', 'is_required' => false],
            ],
        ])
        ->assertFormFieldVisible('fields.0.validation_rules.min_value')
        ->assertFormFieldVisible('fields.0.validation_rules.max_value');
});

it('hides all validation rule inputs for a select field (Validation: hidden for select)', function () {
    $creator = User::factory()->create();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'Select no validation',
            'fields' => [
                ['type' => 'select', 'label' => 'Pick one', 'is_required' => false, 'options' => ['a' => 'Alpha']],
            ],
        ])
        ->assertFormFieldHidden('fields.0.validation_rules.min_length')
        ->assertFormFieldHidden('fields.0.validation_rules.max_length')
        ->assertFormFieldHidden('fields.0.validation_rules.min_value')
        ->assertFormFieldHidden('fields.0.validation_rules.max_value')
        ->assertFormFieldHidden('fields.0.validation_rules.pattern');
});

it('rejects a non-compiling regex on save (Pattern compile rejection)', function () {
    $creator = User::factory()->create();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'Bad regex',
            'fields' => [
                [
                    'type' => 'text',
                    'label' => 'Plain',
                    'is_required' => false,
                    'validation_rules' => ['pattern' => '['],
                ],
            ],
        ])
        ->call('create')
        ->assertHasFormErrors(['fields.0.validation_rules.pattern']);
});

it('rejects a pattern longer than 255 characters on save (Pattern length cap)', function () {
    $creator = User::factory()->create();

    $longPattern = str_repeat('a', 256);

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'Too long regex',
            'fields' => [
                [
                    'type' => 'text',
                    'label' => 'Plain',
                    'is_required' => false,
                    'validation_rules' => ['pattern' => $longPattern],
                ],
            ],
        ])
        ->call('create')
        ->assertHasFormErrors(['fields.0.validation_rules.pattern']);
});

it('persists validation_rules on create and reloads them on edit (Persistence)', function () {
    $creator = User::factory()->create();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'Persisted rules',
            'fields' => [
                [
                    'type' => 'text',
                    'label' => 'Bio',
                    'is_required' => true,
                    'validation_rules' => [
                        'min_length' => 5,
                        'max_length' => 100,
                        'pattern' => '^[a-z]+$',
                    ],
                ],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $form = Form::where('title', 'Persisted rules')->first();
    $field = $form->fields->first();

    // Filament stores only the visible-and-submitted keys (hidden fields
    // are not written to state). The model contract reads only the
    // relevant keys per type; storing only the relevant keys is fine.
    expect($field->validation_rules)->toBe([
        'min_length' => 5,
        'max_length' => 100,
        'pattern' => '^[a-z]+$',
    ]);

    // The Edit form must reload the values into the dot-notation field
    // paths. Repeater rows are keyed by `record-{id}`; look up the row key
    // dynamically so the test is robust to record-id changes.
    $rowKey = "record-{$field->id}";

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertSchemaStateSet([
            "fields.{$rowKey}.validation_rules.min_length" => 5,
            "fields.{$rowKey}.validation_rules.max_length" => 100,
            "fields.{$rowKey}.validation_rules.pattern" => '^[a-z]+$',
        ]);
});

it('persists number validation_rules on create (Number persistence)', function () {
    $creator = User::factory()->create();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'Number rules',
            'fields' => [
                [
                    'type' => 'number',
                    'label' => 'Age',
                    'is_required' => true,
                    'validation_rules' => [
                        'min_value' => 0,
                        'max_value' => 120,
                    ],
                ],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $form = Form::where('title', 'Number rules')->first();

    expect($form->fields->first()->validation_rules)->toBe([
        'min_value' => 0,
        'max_value' => 120,
    ]);
});
