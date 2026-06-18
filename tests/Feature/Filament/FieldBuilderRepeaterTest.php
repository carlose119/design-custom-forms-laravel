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
            'record-' . $second->id => $fieldData($second),
            'record-' . $first->id => $fieldData($first),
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
                'record-' . $field->id => ['type' => 'text', 'label' => 'New', 'is_required' => true],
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
            'record-' . $keep->id => $keepData,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($form->fresh()->fields)->toHaveCount(1)
        ->and(FormField::find($drop->id))->toBeNull()
        ->and($form->fresh()->fields->first()->id)->toBe($keep->id);
});

it('shows the options editor for a choice field (Visible for select)', function () {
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

it('hides the options editor for a text field (Hidden for text)', function () {
    $creator = User::factory()->create();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'Options hidden',
            'fields' => [
                ['type' => 'text', 'label' => 'Plain', 'is_required' => false],
            ],
        ])
        ->assertFormFieldHidden('fields.0.options');
});
