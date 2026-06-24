<?php

use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Models\Form;
use App\Models\Response;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Metrics Infolist (US-43)
|--------------------------------------------------------------------------
| Covers the Metrics section on the EditForm page:
|  - Section renders for owner with correct response counts
|  - Responses today filtered by submitted_at >= start of today
|  - Responses this week filtered by submitted_at >= start of week
|  - Progress toward max_responses when set
|  - Section blocked for non-owner (403)
|  - Section visible for form with zero responses
*/

it('renders the Metrics section on the EditForm page for the owner', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    Response::factory()->for($form)->count(3)->create();

    Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertSeeText('Metrics')
        ->assertSeeText('Total Responses')
        ->assertSeeText('Responses Today')
        ->assertSeeText('Responses This Week');
});

it('shows the correct total response count', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    Response::factory()->for($form)->count(5)->create();

    Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertSeeTextInOrder(['Total Responses', '5']);
});

it('shows the correct responses today count', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();

    // Responses from today
    Response::factory()->for($form)->create(['submitted_at' => now()->startOfDay()->addHours(2)]);
    Response::factory()->for($form)->create(['submitted_at' => now()]);

    // Response from yesterday (should not be counted)
    Response::factory()->for($form)->create(['submitted_at' => now()->subDay()]);

    Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertSeeTextInOrder(['Responses Today', '2']);
});

it('shows the correct responses this week count', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();

    // Responses from this week
    Response::factory()->for($form)->create(['submitted_at' => now()->startOfWeek()->addDays(2)]);
    Response::factory()->for($form)->create(['submitted_at' => now()]);

    // Response from last week (should not be counted)
    Response::factory()->for($form)->create(['submitted_at' => now()->subWeek()]);

    Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertSeeTextInOrder(['Responses This Week', '2']);
});

it('shows progress toward max_responses when set', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create(['max_responses' => 10]);
    Response::factory()->for($form)->count(4)->create();

    Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertSeeText('4 / 10')
        ->assertSeeText('40%');
});

it('does not show progress when max_responses is not set', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create(['max_responses' => null]);
    Response::factory()->for($form)->count(5)->create();

    Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertDontSeeText('40%');
});

it('blocks the Metrics section for a non-owner (403)', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $form = Form::factory()->for($owner)->create();

    $response = $this->actingAs($other)->get("/admin/forms/{$form->id}/edit");

    expect($response->status())->toBeIn([403, 404]);
});

it('renders the Metrics section for a form with zero responses', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();

    Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertSeeText('Metrics')
        ->assertSeeTextInOrder(['Total Responses', '0'])
        ->assertSeeTextInOrder(['Responses Today', '0'])
        ->assertSeeTextInOrder(['Responses This Week', '0']);
});
