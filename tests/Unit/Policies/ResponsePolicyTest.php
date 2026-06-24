<?php

use App\Models\Form;
use App\Models\Response;
use App\Models\User;
use App\Policies\ResponsePolicy;
use Illuminate\Support\Facades\Gate;

/*
|--------------------------------------------------------------------------
| ResponsePolicy — ownership authorization (Unit)
|--------------------------------------------------------------------------
| Mirrors the FormPolicy pattern: every delete ability is granted only to
| the creator who owns the form that the response belongs to. The resource
| query scoping already hides other creators' responses from lists; this
| policy is the per-record defense-in-depth layer for direct access.
| Auto-discovered by convention for App\Models\Response.
*/

it('allows the form owner to delete a response (Owner allowed)', function () {
    $owner = User::factory()->create();
    $form = Form::factory()->for($owner)->create();
    $response = Response::factory()->for($form)->create();

    $policy = new ResponsePolicy;

    expect($policy->delete($owner, $response))->toBeTrue();
});

it('denies a non-owner from deleting a response (Non-owner denied)', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $form = Form::factory()->for($owner)->create();
    $response = Response::factory()->for($form)->create();

    $policy = new ResponsePolicy;

    expect($policy->delete($intruder, $response))->toBeFalse();
});

it('resolves the delete ability through Gate for the form owner and denies it for non-owners (Gate integration)', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $form = Form::factory()->for($owner)->create();
    $response = Response::factory()->for($form)->create();

    expect(Gate::forUser($owner)->allows('delete', $response))->toBeTrue()
        ->and(Gate::forUser($intruder)->allows('delete', $response))->toBeFalse();
});
