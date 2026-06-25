<?php

use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Filament\Resources\FormResource\RelationManagers\WebhooksRelationManager;
use App\Livewire\Public\PublicForm;
use App\Models\Form;
use App\Models\FormField;
use App\Models\User;
use App\Models\Webhook;
use App\Services\WebhookDispatcher;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| V3 — Webhooks
|--------------------------------------------------------------------------
| Coverage matrix:
| - Webhook model casts events to array
| - Webhook creates with valid data
| - Webhook dispatches HTTP POST on response submission
| - Webhook includes HMAC signature header when secret is set
| - Webhook updates last_triggered_at and last_status_code
| - Webhook fails gracefully (doesn't block response submission)
| - Admin UI renders webhook section
| - Webhooks persist via admin
*/

it('casts events to array and is_active to boolean', function () {
    $webhook = Webhook::factory()->create([
        'events' => ['response.submitted'],
        'is_active' => true,
    ]);

    expect($webhook->events)->toBeArray()
        ->and($webhook->events)->toBe(['response.submitted'])
        ->and($webhook->is_active)->toBeTrue()
        ->and($webhook->is_active)->toBeBool();
});

it('creates a webhook with valid data', function () {
    $webhook = Webhook::factory()->create([
        'url' => 'https://example.com/webhook',
        'secret' => 'my-secret',
        'events' => ['response.submitted'],
        'is_active' => true,
    ]);

    expect($webhook)->toBeInstanceOf(Webhook::class)
        ->and($webhook->url)->toBe('https://example.com/webhook')
        ->and($webhook->secret)->toBe('my-secret')
        ->and($webhook->events)->toBe(['response.submitted'])
        ->and($webhook->is_active)->toBeTrue()
        ->and($webhook->form_id)->not->toBeNull()
        ->and($webhook->last_triggered_at)->toBeNull()
        ->and($webhook->last_status_code)->toBeNull();
});

it('belongs to a form', function () {
    $form = Form::factory()->create();
    $webhook = Webhook::factory()->for($form)->create();

    expect($webhook->form)->not->toBeNull()
        ->and($webhook->form->id)->toBe($form->id);
});

it('dispatches HTTP POST to active webhooks on response submission', function () {
    Http::fake();

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    Webhook::factory()->for($form)->create([
        'url' => 'https://example.com/hook',
        'events' => ['response.submitted'],
        'is_active' => true,
        'secret' => null,
    ]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'test value')
        ->call('submit')
        ->assertHasNoErrors();

    Http::assertSent(function ($request) {
        return $request->url() === 'https://example.com/hook'
            && $request->method() === 'POST'
            && $request->hasHeader('Content-Type')
            && str_contains($request->header('Content-Type')[0] ?? '', 'application/json');
    });
});

it('sends correct JSON payload structure in webhook', function () {
    Http::fake();

    $form = Form::factory()->create(['title' => 'Test Form']);
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    Webhook::factory()->for($form)->create([
        'url' => 'https://example.com/hook',
        'events' => ['response.submitted'],
        'is_active' => true,
    ]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'Alice')
        ->call('submit')
        ->assertHasNoErrors();

    Http::assertSent(function ($request) use ($form) {
        $data = $request->data();

        return $data['event'] === 'response.submitted'
            && $data['form']['id'] === $form->id
            && $data['form']['title'] === 'Test Form'
            && $data['form']['slug'] === $form->slug
            && isset($data['response']['id'])
            && isset($data['response']['submitted_at'])
            && is_array($data['response']['data']);
    });
});

it('includes HMAC signature header when secret is set', function () {
    Http::fake();

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    Webhook::factory()->for($form)->create([
        'url' => 'https://example.com/hook',
        'events' => ['response.submitted'],
        'is_active' => true,
        'secret' => 'my-secret-key',
    ]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'Alice')
        ->call('submit')
        ->assertHasNoErrors();

    Http::assertSent(function ($request) {
        return $request->hasHeader('X-Webhook-Signature')
            && ! empty($request->header('X-Webhook-Signature')[0]);
    });
});

it('does not include HMAC signature header when secret is null', function () {
    Http::fake();

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    Webhook::factory()->for($form)->create([
        'url' => 'https://example.com/hook',
        'events' => ['response.submitted'],
        'is_active' => true,
        'secret' => null,
    ]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'Alice')
        ->call('submit')
        ->assertHasNoErrors();

    Http::assertSent(function ($request) {
        return ! $request->hasHeader('X-Webhook-Signature')
            || empty($request->header('X-Webhook-Signature')[0]);
    });
});

it('updates last_triggered_at and last_status_code after dispatch', function () {
    Http::fake();

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    $webhook = Webhook::factory()->for($form)->create([
        'url' => 'https://example.com/hook',
        'events' => ['response.submitted'],
        'is_active' => true,
    ]);

    expect($webhook->last_triggered_at)->toBeNull()
        ->and($webhook->last_status_code)->toBeNull();

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'test')
        ->call('submit')
        ->assertHasNoErrors();

    $webhook->refresh();

    expect($webhook->last_triggered_at)->not->toBeNull()
        ->and($webhook->last_status_code)->toBe(200);
});

it('records 500 status code when webhook endpoint fails', function () {
    Http::fake(fn () => Http::response([], 500));

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    $webhook = Webhook::factory()->for($form)->create([
        'url' => 'https://example.com/fail',
        'events' => ['response.submitted'],
        'is_active' => true,
    ]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'test')
        ->call('submit')
        ->assertHasNoErrors();

    $webhook->refresh();

    expect($webhook->last_status_code)->toBe(500);
});

it('does not dispatch to inactive webhooks', function () {
    Http::fake();

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    Webhook::factory()->for($form)->create([
        'url' => 'https://example.com/hook',
        'events' => ['response.submitted'],
        'is_active' => false,
    ]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'test')
        ->call('submit')
        ->assertHasNoErrors();

    Http::assertNothingSent();
});

it('does not dispatch to webhooks without the response.submitted event', function () {
    Http::fake();

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    Webhook::factory()->for($form)->create([
        'url' => 'https://example.com/hook',
        'events' => ['response.updated'],
        'is_active' => true,
    ]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'test')
        ->call('submit')
        ->assertHasNoErrors();

    Http::assertNothingSent();
});

it('fails gracefully when webhook dispatch throws exception', function () {
    Http::fake(fn () => throw new \RuntimeException('Connection refused'));

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    Webhook::factory()->for($form)->create([
        'url' => 'https://example.com/hook',
        'events' => ['response.submitted'],
        'is_active' => true,
    ]);

    // The response submission MUST succeed despite webhook failure
    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'test')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSee('Thank you');

    expect($form->responses()->count())->toBe(1);
});

it('fails gracefully when webhook URL times out', function () {
    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 28'));

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    Webhook::factory()->for($form)->create([
        'url' => 'https://example.com/slow',
        'events' => ['response.submitted'],
        'is_active' => true,
    ]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'test')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSee('Thank you');

    expect($form->responses()->count())->toBe(1);
});

it('dispatches to multiple active webhooks for the same form', function () {
    Http::fake();

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    Webhook::factory()->for($form)->create([
        'url' => 'https://example.com/hook-1',
        'events' => ['response.submitted'],
        'is_active' => true,
    ]);
    Webhook::factory()->for($form)->create([
        'url' => 'https://example.com/hook-2',
        'events' => ['response.submitted'],
        'is_active' => true,
    ]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", 'test')
        ->call('submit')
        ->assertHasNoErrors();

    Http::assertSentCount(2);
});

/*
|--------------------------------------------------------------------------
| Admin UI — Webhooks Relation Manager
|--------------------------------------------------------------------------
*/

it('renders the webhooks relation manager on the edit form', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertSee('Webhooks');
});

it('lists webhooks for a form in the relation manager', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    $webhook = Webhook::factory()->for($form)->create([
        'url' => 'https://example.com/hook',
        'events' => ['response.submitted'],
    ]);

    Livewire::actingAs($creator)
        ->test(WebhooksRelationManager::class, ['ownerRecord' => $form, 'pageClass' => EditForm::class])
        ->assertCanSeeTableRecords([$webhook]);
});

it('can create a webhook via the relation manager', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(WebhooksRelationManager::class, ['ownerRecord' => $form, 'pageClass' => EditForm::class])
        ->callTableAction('create', data: [
            'url' => 'https://example.com/new-hook',
            'secret' => 'my-secret',
            'events' => ['response.submitted'],
            'is_active' => true,
        ])
        ->assertHasNoTableActionErrors();

    $webhook = Webhook::where('form_id', $form->id)->first();

    expect($webhook)->not->toBeNull()
        ->and($webhook->url)->toBe('https://example.com/new-hook')
        ->and($webhook->secret)->toBe('my-secret')
        ->and($webhook->events)->toBe(['response.submitted'])
        ->and($webhook->is_active)->toBeTrue();
});

it('can delete a webhook via the relation manager', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    $webhook = Webhook::factory()->for($form)->create([
        'url' => 'https://example.com/hook',
    ]);

    Livewire::actingAs($creator)
        ->test(WebhooksRelationManager::class, ['ownerRecord' => $form, 'pageClass' => EditForm::class])
        ->callTableAction('delete', $webhook)
        ->assertHasNoTableActionErrors();

    expect(Webhook::find($webhook->id))->toBeNull();
});

it('cascades webhook deletion when a form is deleted', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();
    Webhook::factory()->for($form)->count(3)->create();

    expect($form->webhooks()->count())->toBe(3);

    $form->delete();

    expect(Webhook::where('form_id', $form->id)->count())->toBe(0);
});
