<?php

use App\Enums\FormStatus;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use App\Models\ResponseValue;
use App\Models\User;

/*
|--------------------------------------------------------------------------
| V3 — API Access (Sanctum)
|--------------------------------------------------------------------------
| Coverage matrix:
| - Unauthenticated requests are rejected with 401
| - Authenticated user can list their own forms
| - Authenticated user cannot list forms belonging to other users
| - Authenticated user can list responses for their own form
| - Authenticated user cannot list responses for another user's form (403)
| - Authenticated user can fetch a single response with all field values
| - POST creates a response with the supplied field values
| - POST rejects submissions with missing required fields (422)
| - POST rejects submissions to a draft form (422 with status error)
| - API returns paginated results (50 per page)
*/

it('rejects unauthenticated requests with 401 (Unauthenticated access denied)', function () {
    $this->getJson('/api/v1/forms')
        ->assertStatus(401);
});

it('rejects unauthenticated requests to a specific form with 401 (Unauthenticated single-form access denied)', function () {
    $form = Form::factory()->create();

    $this->getJson("/api/v1/forms/{$form->id}/responses")
        ->assertStatus(401);
});

it('rejects unauthenticated POST requests with 401 (Unauthenticated POST denied)', function () {
    $form = Form::factory()->create();
    FormField::factory()->for($form)->create(['type' => 'text', 'sort_order' => 1]);

    $this->postJson("/api/v1/forms/{$form->id}/responses", [
        "field_{$form->fields->first()->id}" => 'value',
    ])->assertStatus(401);
});

it('lists the authenticated user\'s forms (Authenticated user can list their own forms)', function () {
    $user = User::factory()->create();
    $ownForm = Form::factory()->for($user)->create(['title' => 'My form']);
    Form::factory()->create(['title' => 'Someone else\'s form']);

    $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/forms');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $ownForm->id)
        ->assertJsonPath('data.0.title', 'My form');
});

it('does not list forms belonging to other users (Authenticated user cannot list forms belonging to others)', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    Form::factory()->for($other)->create(['title' => 'Other creator form']);
    Form::factory()->for($user)->create(['title' => 'My form']);

    $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/forms');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'My form');
});

it('returns the form shape with id, title, slug, status, response_count (Form resource exposes documented fields)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create([
        'title' => 'Customer Feedback',
        'status' => FormStatus::Published,
    ]);
    Response::factory()->for($form)->count(3)->create();

    $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/forms');

    $response->assertOk()
        ->assertJsonStructure([
            'data' => [
                '*' => ['id', 'title', 'slug', 'status', 'response_count', 'created_at'],
            ],
        ])
        ->assertJsonPath('data.0.response_count', 3)
        ->assertJsonPath('data.0.status', 'published');
});

it('lists responses for the authenticated user\'s form (Authenticated user can list responses for their form)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    Response::factory()->for($form)->count(3)->create();

    $response = $this->actingAs($user, 'sanctum')
        ->getJson("/api/v1/forms/{$form->id}/responses");

    $response->assertOk()
        ->assertJsonCount(3, 'data');
});

it('returns 403 when listing responses for another user\'s form (Cross-creator responses listing denied)', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $form = Form::factory()->for($owner)->create();
    Response::factory()->for($form)->count(2)->create();

    $this->actingAs($intruder, 'sanctum')
        ->getJson("/api/v1/forms/{$form->id}/responses")
        ->assertStatus(403);
});

it('returns a single response with all field values (Authenticated user can get a single response with values)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $name = FormField::factory()->for($form)->create([
        'type' => 'text',
        'label' => 'Full Name',
        'sort_order' => 1,
    ]);
    $email = FormField::factory()->for($form)->create([
        'type' => 'email',
        'label' => 'Email',
        'sort_order' => 2,
    ]);

    $response = Response::factory()->for($form)->create();
    ResponseValue::factory()->create([
        'response_id' => $response->id,
        'form_field_id' => $name->id,
        'value' => 'Alice',
    ]);
    ResponseValue::factory()->create([
        'response_id' => $response->id,
        'form_field_id' => $email->id,
        'value' => 'alice@example.com',
    ]);

    $api = $this->actingAs($user, 'sanctum')
        ->getJson("/api/v1/forms/{$form->id}/responses/{$response->id}");

    $api->assertOk()
        ->assertJsonPath('data.id', $response->id)
        ->assertJsonPath('data.values.Full Name', 'Alice')
        ->assertJsonPath('data.values.Email', 'alice@example.com');
});

it('returns 404 when fetching a response that does not belong to the form (Cross-form response access denied)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $otherForm = Form::factory()->for($user)->create();
    $otherResponse = Response::factory()->for($otherForm)->create();

    $this->actingAs($user, 'sanctum')
        ->getJson("/api/v1/forms/{$form->id}/responses/{$otherResponse->id}")
        ->assertStatus(404);
});

it('returns 403 when fetching another user\'s response (Cross-creator response fetch denied)', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $form = Form::factory()->for($owner)->create();
    $response = Response::factory()->for($form)->create();

    $this->actingAs($intruder, 'sanctum')
        ->getJson("/api/v1/forms/{$form->id}/responses/{$response->id}")
        ->assertStatus(403);
});

it('creates a response with the supplied values via POST (POST creates a response with correct values)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $name = FormField::factory()->for($form)->create([
        'type' => 'text',
        'label' => 'Full Name',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $email = FormField::factory()->for($form)->create([
        'type' => 'email',
        'label' => 'Email Address',
        'is_required' => true,
        'sort_order' => 2,
    ]);
    $form->publish();

    $api = $this->actingAs($user, 'sanctum')
        ->postJson("/api/v1/forms/{$form->id}/responses", [
            "field_{$name->id}" => 'Alice',
            "field_{$email->id}" => 'alice@example.com',
        ]);

    $api->assertStatus(201)
        ->assertJsonPath('data.values.Full Name', 'Alice')
        ->assertJsonPath('data.values.Email Address', 'alice@example.com');

    $this->assertDatabaseHas('responses', ['form_id' => $form->id]);
    $this->assertDatabaseHas('response_values', [
        'form_field_id' => $name->id,
        'value' => 'Alice',
    ]);
    $this->assertDatabaseHas('response_values', [
        'form_field_id' => $email->id,
        'value' => 'alice@example.com',
    ]);
});

it('rejects POST with missing required fields returning 422 (POST rejects missing required fields)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    $api = $this->actingAs($user, 'sanctum')
        ->postJson("/api/v1/forms/{$form->id}/responses", []);

    $api->assertStatus(422)
        ->assertJsonValidationErrors(["field_{$field->id}"]);
});

it('rejects POST to a draft form returning 422 with status error (POST rejects submission to a draft form)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create([
        'status' => FormStatus::Draft,
    ]);
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);

    $api = $this->actingAs($user, 'sanctum')
        ->postJson("/api/v1/forms/{$form->id}/responses", [
            "field_{$field->id}" => 'value',
        ]);

    $api->assertStatus(422)
        ->assertJsonValidationErrors(['status']);
});

it('paginates responses with 50 per page (API returns paginated results, 50 per page)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    Response::factory()->for($form)->count(75)->create();

    $response = $this->actingAs($user, 'sanctum')
        ->getJson("/api/v1/forms/{$form->id}/responses");

    $response->assertOk()
        ->assertJsonCount(50, 'data')
        ->assertJsonPath('meta.per_page', 50)
        ->assertJsonPath('meta.total', 75);

    // Second page should have the remaining 25 records
    $page2 = $this->actingAs($user, 'sanctum')
        ->getJson("/api/v1/forms/{$form->id}/responses?page=2");

    $page2->assertOk()
        ->assertJsonCount(25, 'data');
});
