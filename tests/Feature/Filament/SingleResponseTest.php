<?php

use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Livewire\Public\PublicForm;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use Livewire\Livewire;

it('allows first submission on a form with single_response enabled', function () {
    $form = Form::factory()->create(['single_response' => true]);
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'First submission')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSee('Thank you');

    expect(Response::where('form_id', $form->id)->count())->toBe(1);
});

it('blocks second submission when cookie exists for single_response form', function () {
    $form = Form::factory()->create(['single_response' => true]);
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    $cookieName = "form_response_{$form->id}";

    // Submit via HTTP with cookie present — should be blocked
    $this->withCookies([$cookieName => '1'])
        ->post('/f/'.$form->slug, [
            'data' => ["field_{$field->id}" => 'Second submission'],
        ]);

    // No response should be created because the cookie blocked submission
    expect(Response::where('form_id', $form->id)->count())->toBe(0);
});

it('allows multiple submissions when single_response is disabled', function () {
    $form = Form::factory()->create(['single_response' => false]);
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    // First submission
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'First submission')
        ->call('submit')
        ->assertHasNoErrors();

    // Second submission should succeed
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'Second submission')
        ->call('submit')
        ->assertHasNoErrors();

    expect(Response::where('form_id', $form->id)->count())->toBe(2);
});

it('sets a cookie after first submission when single_response is enabled', function () {
    $form = Form::factory()->create(['single_response' => true]);
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'First submission')
        ->call('submit')
        ->assertHasNoErrors();

    // Verify the cookie is set in the response
    $cookieName = "form_response_{$form->id}";
    $response = $this->get('/f/'.$form->slug);
    $response->assertCookie($cookieName);
});

it('shows already submitted message when cookie exists for single_response form', function () {
    $form = Form::factory()->create(['single_response' => true]);
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    $cookieName = "form_response_{$form->id}";

    $this->withCookies([$cookieName => '1'])
        ->get('/f/'.$form->slug)
        ->assertSee('Ya has enviado una respuesta')
        ->assertSee('Gracias por tu participación')
        ->assertDontSeeHtml('<button');
});

it('persists single_response toggle via admin', function () {
    $owner = \App\Models\User::factory()->create();
    $form = Form::factory()->for($owner)->create(['single_response' => false]);

    Livewire::actingAs($owner)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->fillForm(['single_response' => true])
        ->call('save');

    expect($form->fresh()->single_response)->toBeTrue();
});

it('does not set cookie when single_response is disabled', function () {
    $form = Form::factory()->create(['single_response' => false]);
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'First submission')
        ->call('submit')
        ->assertHasNoErrors();

    // No cookie should be set
    $cookieName = "form_response_{$form->id}";
    $response = $this->get('/f/'.$form->slug);
    $response->assertCookieMissing($cookieName);
});
