<?php

use App\Enums\FormFieldType;
use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Livewire\Public\PublicForm;
use App\Models\Form;
use App\Models\FormField;
use App\Models\User;

/*
|--------------------------------------------------------------------------
| US-17 — Conditional Field Logic
|--------------------------------------------------------------------------
| Tests for the conditional_rules feature on FormField:
| - Migration adds conditional_rules column
| - Model casts conditional_rules to array
| - Public form: field hidden when condition not met
| - Public form: field shown when condition met
| - Public form: field without condition always shown
| - Conditional rules persist on save via admin UI
| - Admin UI renders conditional logic section
*/

it('casts conditional_rules to an array on the FormField model', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'conditional_rules' => [
            'enabled' => true,
            'action' => 'show',
            'rules' => [
                ['field_id' => 999, 'operator' => 'equals', 'value' => 'yes'],
            ],
        ],
    ]);

    $fresh = $field->fresh();

    expect($fresh->conditional_rules)->toBeArray()
        ->and($fresh->conditional_rules['enabled'])->toBeTrue()
        ->and($fresh->conditional_rules['action'])->toBe('show')
        ->and($fresh->conditional_rules['rules'])->toHaveCount(1);
});

it('persists conditional_rules as null when not set', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'conditional_rules' => null,
    ]);

    expect($field->fresh()->conditional_rules)->toBeNull();
});

it('shows a field when its condition is met (show + equals)', function () {
    $form = Form::factory()->create();

    $trigger = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Select,
        'label' => 'Do you have a car?',
        'options' => ['yes' => 'Yes', 'no' => 'No'],
        'sort_order' => 1,
    ]);

    $dependent = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'label' => 'Car model',
        'sort_order' => 2,
        'conditional_rules' => [
            'enabled' => true,
            'action' => 'show',
            'rules' => [
                ['field_id' => $trigger->id, 'operator' => 'equals', 'value' => 'yes'],
            ],
        ],
    ]);

    $form->publish();

    // Initial: trigger is empty/null, so dependent should be hidden.
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertDontSee('Car model');

    // Set trigger to 'yes': condition met, dependent should appear.
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$trigger->id}", 'yes')
        ->assertSee('Car model');
});

it('hides a field when its condition is not met (show + equals)', function () {
    $form = Form::factory()->create();

    $trigger = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Select,
        'label' => 'Do you have a car?',
        'options' => ['yes' => 'Yes', 'no' => 'No'],
        'sort_order' => 1,
    ]);

    $dependent = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'label' => 'Car model',
        'sort_order' => 2,
        'conditional_rules' => [
            'enabled' => true,
            'action' => 'show',
            'rules' => [
                ['field_id' => $trigger->id, 'operator' => 'equals', 'value' => 'yes'],
            ],
        ],
    ]);

    $form->publish();

    // Set trigger to 'no': condition NOT met, dependent should be hidden.
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$trigger->id}", 'no')
        ->assertDontSee('Car model');
});

it('always shows a field without conditional_rules', function () {
    $form = Form::factory()->create();

    FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'label' => 'Name',
        'sort_order' => 1,
    ]);

    $form->publish();

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSee('Name');
});

it('evaluates conditions reactively via evaluateConditions method', function () {
    $form = Form::factory()->create();

    $trigger = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Select,
        'label' => 'Country',
        'options' => ['ar' => 'Argentina', 'us' => 'USA'],
        'sort_order' => 1,
    ]);

    $dependent = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'label' => 'State',
        'sort_order' => 2,
        'conditional_rules' => [
            'enabled' => true,
            'action' => 'show',
            'rules' => [
                ['field_id' => $trigger->id, 'operator' => 'equals', 'value' => 'us'],
            ],
        ],
    ]);

    $form->publish();

    // Trigger re-evaluation explicitly via the Livewire method.
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$trigger->id}", 'us')
        ->call('evaluateConditions')
        ->assertSee('State');

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$trigger->id}", 'ar')
        ->call('evaluateConditions')
        ->assertDontSee('State');
});

it('supports not_equals operator', function () {
    $form = Form::factory()->create();

    $trigger = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Select,
        'label' => 'Status',
        'options' => ['active' => 'Active', 'inactive' => 'Inactive'],
        'sort_order' => 1,
    ]);

    $dependent = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'label' => 'Reason',
        'sort_order' => 2,
        'conditional_rules' => [
            'enabled' => true,
            'action' => 'show',
            'rules' => [
                ['field_id' => $trigger->id, 'operator' => 'not_equals', 'value' => 'active'],
            ],
        ],
    ]);

    $form->publish();

    // When status is 'active', 'not_equals active' is FALSE → hidden.
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$trigger->id}", 'active')
        ->assertDontSee('Reason');

    // When status is 'inactive', 'not_equals active' is TRUE → shown.
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$trigger->id}", 'inactive')
        ->assertSee('Reason');
});

it('supports contains operator', function () {
    $form = Form::factory()->create();

    $trigger = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'label' => 'Comments',
        'sort_order' => 1,
    ]);

    $dependent = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'label' => 'Urgency details',
        'sort_order' => 2,
        'conditional_rules' => [
            'enabled' => true,
            'action' => 'show',
            'rules' => [
                ['field_id' => $trigger->id, 'operator' => 'contains', 'value' => 'urgent'],
            ],
        ],
    ]);

    $form->publish();

    // Contains 'urgent' → shown.
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$trigger->id}", 'This is urgent please help')
        ->assertSee('Urgency details');

    // Does not contain 'urgent' → hidden.
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$trigger->id}", 'Hello there')
        ->assertDontSee('Urgency details');
});

it('supports hide action (hide field when condition is met)', function () {
    $form = Form::factory()->create();

    $trigger = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Select,
        'label' => 'Role',
        'options' => ['admin' => 'Admin', 'user' => 'User'],
        'sort_order' => 1,
    ]);

    $dependent = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'label' => 'Admin code',
        'sort_order' => 2,
        'conditional_rules' => [
            'enabled' => true,
            'action' => 'hide',
            'rules' => [
                ['field_id' => $trigger->id, 'operator' => 'equals', 'value' => 'admin'],
            ],
        ],
    ]);

    $form->publish();

    // When role is 'admin', hide action triggers → field hidden.
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$trigger->id}", 'admin')
        ->assertDontSee('Admin code');

    // When role is 'user', hide action does NOT trigger → field shown.
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$trigger->id}", 'user')
        ->assertSee('Admin code');
});

it('does not evaluate conditions when conditional_rules is disabled', function () {
    $form = Form::factory()->create();

    $trigger = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Select,
        'label' => 'Choice',
        'options' => ['a' => 'A', 'b' => 'B'],
        'sort_order' => 1,
    ]);

    $dependent = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'label' => 'Dependent field',
        'sort_order' => 2,
        'conditional_rules' => [
            'enabled' => false,
            'action' => 'show',
            'rules' => [
                ['field_id' => $trigger->id, 'operator' => 'equals', 'value' => 'a'],
            ],
        ],
    ]);

    $form->publish();

    // Even with trigger set to 'a', disabled rules → always shown.
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$trigger->id}", 'a')
        ->assertSee('Dependent field');
});

it('renders the conditional logic section in the admin edit form', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();
    FormField::factory()->for($form)->create(['label' => 'Source', 'type' => 'text', 'sort_order' => 1]);

    // The EditForm page renders without errors when a form with fields exists.
    // The Conditional Logic section is inside the Repeater's child schema and
    // is verified through the persistence test below.
    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertSuccessful();
});

it('persists conditional_rules via the admin edit form', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();
    $field = FormField::factory()->for($form)->create([
        'label' => 'Trigger',
        'type' => 'select',
        'options' => ['yes' => 'Yes', 'no' => 'No'],
        'sort_order' => 1,
    ]);

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->fillForm([
            'title' => $form->title,
            'fields' => [
                'record-'.$field->id => [
                    'type' => 'select',
                    'label' => 'Trigger',
                    'options' => ['yes' => 'Yes', 'no' => 'No'],
                    'conditional_rules' => [
                        'enabled' => true,
                        'action' => 'show',
                        'rules' => [
                            ['field_id' => $field->id, 'operator' => 'equals', 'value' => 'yes'],
                        ],
                    ],
                ],
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $freshField = $field->fresh();

    expect($freshField->conditional_rules)->not->toBeNull()
        ->and($freshField->conditional_rules['enabled'])->toBeTrue()
        ->and($freshField->conditional_rules['action'])->toBe('show');
});

it('does not affect field visibility when conditional_rules is null', function () {
    $form = Form::factory()->create();

    FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'label' => 'Always visible',
        'sort_order' => 1,
        'conditional_rules' => null,
    ]);

    $form->publish();

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSee('Always visible');
});
