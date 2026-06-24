<?php

use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Models\Form;
use App\Models\FormField;
use App\Models\User;
use Livewire\Livewire;

it('renders form fields for the owner in preview mode (Preview renders fields)', function () {
    $owner = User::factory()->create();
    $form = Form::factory()->for($owner)->create();
    FormField::factory()->for($form)->create(['label' => 'Email Address', 'type' => 'email', 'sort_order' => 1]);

    $response = $this->actingAs($owner)->get(route('forms.preview', $form->id));

    $response->assertOk()
        ->assertSee('Email Address');
});

it('blocks preview for non-owner (Non-owner 403)', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $form = Form::factory()->for($owner)->create();

    $response = $this->actingAs($other)->get(route('forms.preview', $form->id));

    expect($response->status())->toBeIn([403, 404]);
});

it('renders draft form fields in preview mode (Draft preview works)', function () {
    $owner = User::factory()->create();
    $form = Form::factory()->for($owner)->create(['status' => 'draft']);
    FormField::factory()->for($form)->create(['label' => 'Name', 'type' => 'text', 'sort_order' => 1]);

    $response = $this->actingAs($owner)->get(route('forms.preview', $form->id));

    $response->assertOk()
        ->assertSee('Name');
});

it('hides the submit button in preview mode (Submit hidden in preview)', function () {
    $owner = User::factory()->create();
    $form = Form::factory()->for($owner)->create();
    FormField::factory()->for($form)->create(['label' => 'Question', 'type' => 'text', 'sort_order' => 1]);

    $response = $this->actingAs($owner)->get(route('forms.preview', $form->id));

    $response->assertOk()
        ->assertDontSee('Submit');
});

it('shows a preview action on the EditForm page header (Preview action visible)', function () {
    $owner = User::factory()->create();
    $form = Form::factory()->for($owner)->create();

    Livewire::actingAs($owner)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertActionVisible('preview')
        ->assertActionEnabled('preview');
});
