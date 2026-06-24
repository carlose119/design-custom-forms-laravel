<?php

use App\Enums\FormStatus;
use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Livewire\Public\PublicForm;
use App\Models\Form;
use App\Models\FormField;
use App\Models\User;
use Livewire\Livewire;

it('renders the closure_message field on the Settings section (Closure message field renders)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertSchemaComponentExists('closure_message');
});

it('persists a custom closure_message on save (Closure message persists)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->fillForm([
            'title' => $form->title,
            'closure_message' => 'Sorry, registration is closed.',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($form->fresh()->closure_message)->toBe('Sorry, registration is closed.');
});

it('accepts null closure_message on save (Closure message nullable)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create(['closure_message' => 'Old message']);

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->fillForm([
            'title' => $form->title,
            'closure_message' => null,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($form->fresh()->closure_message)->toBeNull();
});

it('renders custom closure_message on public form when form is closed (Custom message on closed form)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Closed,
        'closure_message' => 'We are no longer accepting responses. Thank you!',
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSee('We are no longer accepting responses. Thank you!')
        ->assertDontSee('This form is not currently accepting responses.');
});

it('renders default message on public form when closure_message is null (Default message when null)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Closed,
        'closure_message' => null,
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSee('This form is not currently accepting responses.');
});

it('renders custom closure_message for not_yet_open forms (Custom message on not yet open)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Published,
        'opens_at' => now()->addDays(7),
        'closure_message' => 'Registration opens next week!',
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSee('Registration opens next week!')
        ->assertDontSee('This form is not yet open.');
});

it('renders custom closure_message for window_closed forms (Custom message on window closed)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Published,
        'closes_at' => now()->subDays(1),
        'closure_message' => 'The submission window has ended.',
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSee('The submission window has ended.')
        ->assertDontSee('This form is closed.');
});

it('renders custom closure_message for cupo_reached forms (Custom message on cupo reached)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Published,
        'max_responses' => 1,
        'closure_message' => 'All spots are filled. Try again later!',
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);
    $form->responses()->create(['submitted_at' => now()]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSee('All spots are filled. Try again later!')
        ->assertDontSee('This form has reached its response limit.');
});

it('uses custom closure_message in submit validation error (Custom message in submit error)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Closed,
        'closure_message' => 'Registration is closed. Contact support.',
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set('data.field_'.$form->fields->first()->id, 'Test')
        ->call('submit')
        ->assertHasErrors(['form']);
});
