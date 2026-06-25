<?php

use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Models\Form;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| V3 — API Access (Sanctum) — Filament action
|--------------------------------------------------------------------------
| Coverage matrix:
| - The EditForm page exposes an "API Token" header action
| - Calling the action with a token name creates a personal access
|   token on the authenticated user's account
| - The action uses the token name supplied by the user (not a
|   hard-coded string)
| - The action is available for any form regardless of status
| - The action is authorized via the `view` ability
*/

it('exposes an API Token header action on the EditForm page (API Token action visible)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();

    Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertActionVisible('apiToken');
});

it('creates a personal access token for the authenticated user (API Token action creates a Sanctum token)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();

    expect(PersonalAccessToken::where('tokenable_id', $user->id)->count())->toBe(0);

    Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->callAction('apiToken', data: ['name' => 'Zapier integration']);

    expect(PersonalAccessToken::where('tokenable_id', $user->id)->count())->toBe(1);
});

it('uses the user-supplied name as the token name (Token name matches user input)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();

    Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->callAction('apiToken', data: ['name' => 'Zapier integration']);

    $token = PersonalAccessToken::where('tokenable_id', $user->id)->first();

    expect($token)->not->toBeNull()
        ->and($token->name)->toBe('Zapier integration');
});

it('stores the token hash (not the plaintext) in the database (Token is stored hashed, not plaintext)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();

    Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->callAction('apiToken', data: ['name' => 'Production CRM']);

    $token = PersonalAccessToken::where('tokenable_id', $user->id)->first();

    // Sanctum stores the SHA-256 hash of the plaintext token. The hash
    // is 64 hex chars; the plaintext is 40+ chars of base62 and is
    // NEVER recoverable from the database row.
    expect($token->token)->toBeString()
        ->and(strlen($token->token))->toBe(64);
});

it('allows the API Token action for any form regardless of status (API Token action always available)', function () {
    $user = User::factory()->create();

    foreach (['draft', 'published', 'closed'] as $status) {
        $form = Form::factory()->for($user)->create(['status' => $status]);

        Livewire::actingAs($user)
            ->test(EditForm::class, ['record' => $form->getKey()])
            ->assertActionVisible('apiToken')
            ->assertActionEnabled('apiToken');
    }
});

it('hides the API Token action for non-owners (Cross-creator API Token action denied)', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $form = Form::factory()->for($owner)->create();

    // The Filament EditForm page scopes the route binding to the
    // authenticated user (FormResource::getEloquentQuery), so a
    // non-owner navigating to the edit URL gets a 404 — the action
    // is never even mounted. We assert the request is denied at the
    // route layer rather than the action layer.
    $this->actingAs($intruder)
        ->get("/admin/forms/{$form->id}/edit")
        ->assertStatus(404);
});
