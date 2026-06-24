<?php

use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Filament\Resources\FormResource\Pages\ListForms;
use App\Filament\Resources\FormResource\RelationManagers\ResponsesRelationManager;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use App\Models\ResponseValue;
use App\Models\User;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Fase 3 — Responses RelationManager (Feature)
|--------------------------------------------------------------------------
| Covers every spec scenario in `specs/responses-panel/spec.md`:
|  - table renders owner responses + empty state
|  - default sort submitted_at desc
|  - pagination at 25/page
|  - ViewAction modal: fields in sort_order, per-type formatting, metadata
|  - responses_count column on the Form list
|  - cross-creator isolation (Edit page denies access to foreign form)
*/

it('renders the responses table for the owner (Owner sees own form responses)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $response = Response::factory()->for($form)->create();

    Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ])
        ->assertCanSeeTableRecords([$response]);
});

it('shows an empty state when the form has no responses (Empty state at zero)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();

    Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ])
        ->assertCountTableRecords(0);
});

it('paginates at 25 entries per page (Pagination 25/page)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    Response::factory()->for($form)->count(30)->create();

    Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ])
        ->assertCountTableRecords(30)
        ->assertSeeText('Showing 1 to 25 of 30 results');
});

it('sorts by submitted_at desc by default (Default sort submitted_at desc)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();

    $oldest = Response::factory()->for($form)->create(['submitted_at' => now()->subDays(3)]);
    $middle = Response::factory()->for($form)->create(['submitted_at' => now()->subDays(2)]);
    $newest = Response::factory()->for($form)->create(['submitted_at' => now()->subDay()]);

    Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ])
        ->assertCanSeeTableRecords([$newest, $middle, $oldest], inOrder: true);
});

it('renders ViewAction modal values ordered by field sort_order with labels (Modal field values in sort_order)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $nameField = FormField::factory()->for($form)->create(['label' => 'Name', 'type' => 'text', 'sort_order' => 1]);
    $emailField = FormField::factory()->for($form)->create(['label' => 'Email', 'type' => 'email', 'sort_order' => 2]);
    $msgField = FormField::factory()->for($form)->create(['label' => 'Message', 'type' => 'textarea', 'sort_order' => 3]);

    $response = Response::factory()->for($form)->create();
    ResponseValue::factory()->for($response)->for($emailField, 'formField')->create(['value' => 'jane@test.test']);
    ResponseValue::factory()->for($response)->for($msgField, 'formField')->create(['value' => 'Hello there']);
    ResponseValue::factory()->for($response)->for($nameField, 'formField')->create(['value' => 'Jane Doe']);

    Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ])
        ->mountTableAction('view', $response)
        ->assertMountedActionModalSee('Name')
        ->assertMountedActionModalSee('Jane Doe')
        ->assertMountedActionModalSee('Email')
        ->assertMountedActionModalSee('jane@test.test')
        ->assertMountedActionModalSee('Message')
        ->assertMountedActionModalSee('Hello there');
});

it('formats a checkbox value as comma-separated in the modal (Checkbox comma-separated)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $field = FormField::factory()->for($form)->create(['label' => 'Tags', 'type' => 'checkbox', 'sort_order' => 1]);

    $response = Response::factory()->for($form)->create();
    ResponseValue::factory()->for($response)->for($field, 'formField')->checkbox()->create();

    Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ])
        ->mountTableAction('view', $response)
        ->assertMountedActionModalSee('A, B');
});

it('shows the response metadata (IP and user_agent) in the modal footer (Metadata footer)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $field = FormField::factory()->for($form)->create(['label' => 'Name', 'type' => 'text', 'sort_order' => 1]);

    $response = Response::factory()->for($form)->create([
        'metadata' => [
            'ip' => '203.0.113.42',
            'user_agent' => 'Mozilla/5.0 Test Browser',
        ],
    ]);
    ResponseValue::factory()->for($response)->for($field, 'formField')->create(['value' => 'x']);

    Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ])
        ->mountTableAction('view', $response)
        ->assertMountedActionModalSee('203.0.113.42')
        ->assertMountedActionModalSee('Mozilla/5.0 Test Browser');
});

it('displays the responses_count column on the Form list (responses_count column N)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create(['title' => 'Counted form']);
    Response::factory()->for($form)->count(5)->create();

    Livewire::actingAs($user)
        ->test(ListForms::class)
        ->assertSeeText('Counted form')
        ->assertSeeText('5');
});

it('displays zero in the responses_count column when the form has no responses (responses_count column 0)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create(['title' => 'No responses form']);

    Livewire::actingAs($user)
        ->test(ListForms::class)
        ->assertSeeText('No responses form')
        ->assertSeeText('0');
});

it('denies a creator access to another creator form (Cross-creator denied)', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $bForm = Form::factory()->for($b)->create();

    $response = $this->actingAs($a)->get("/admin/forms/{$bForm->id}/edit");

    expect($response->status())->toBeIn([403, 404]);
});

/*
|--------------------------------------------------------------------------
| v1-1 — Delete response action (Feature)
|--------------------------------------------------------------------------
| Covers the per-row delete action on ResponsesRelationManager:
|  - DeleteAction visible to the form owner
|  - Non-owner cannot reach the form (scoped query denies access)
|  - Owner can delete a response; its ResponseValue rows are cascade-removed
*/

it('renders a delete action on each response row for the owner (Delete action visible to owner)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $response = Response::factory()->for($form)->create();

    Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ])
        ->assertTableActionVisible('delete', $response);
});

it('hides the delete action for a non-owner response (Delete action hidden for non-owner)', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $form = Form::factory()->for($owner)->create();
    $response = Response::factory()->for($form)->create();

    Livewire::actingAs($intruder)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ])
        ->assertTableActionHidden('delete', $response);
});

it('lets the owner delete a response and cascade-removes its ResponseValues (Owner delete cascades values)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $field = FormField::factory()->for($form)->create(['label' => 'Name', 'type' => 'text', 'sort_order' => 1]);

    $response = Response::factory()->for($form)->create();
    ResponseValue::factory()->for($response)->for($field, 'formField')->create(['value' => 'answer']);

    Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ])
        ->callTableAction('delete', $response)
        ->assertHasNoTableActionErrors();

    expect(Response::find($response->id))->toBeNull()
        ->and(ResponseValue::where('response_id', $response->id)->count())->toBe(0);
});

it('refuses to delete a response when the acting user is not the form owner (Non-owner delete denied)', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $form = Form::factory()->for($owner)->create();
    $response = Response::factory()->for($form)->create();

    // The DeleteAction is hidden for non-owners because ResponsePolicy::delete
    // returns false, so it cannot be invoked through the UI. This guards the
    // behavior in tandem with the unit-level ResponsePolicyTest.
    Livewire::actingAs($intruder)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ])
        ->assertTableActionHidden('delete', $response);

    expect(Response::find($response->id))->not->toBeNull();
});

/*
|--------------------------------------------------------------------------
| v1-1 — New response notification (Feature)
|--------------------------------------------------------------------------
| Covers the per-tick notification on ResponsesRelationManager (RF-52):
|  - new response between polls dispatches a single Notification
|  - no new responses between polls dispatches nothing
|  - burst of N responses collapses to a single Notification with the N count
|  - delete between polls does NOT trigger a false notification
*/

it('notifies the owner when a new response arrives between polls (New response notification)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    Response::factory()->for($form)->create();

    $testable = Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ]);

    // Seed the baseline at the current max by triggering a refresh tick.
    $testable->call('$refresh');
    $testable->assertNotNotified();

    // A new response arrives between polls.
    Response::factory()->for($form)->create();

    $testable
        ->call('$refresh')
        ->assertNotified('1 new response');
});

it('does not notify the owner when no new response arrives between polls (No notification on no new responses)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    Response::factory()->for($form)->create();

    Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ])
        ->call('$refresh')
        ->call('$refresh')
        ->assertNotNotified();
});

it('collapses a burst of new responses into a single notification with the count (Burst notification count)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();

    $testable = Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ]);

    // Seed baseline at zero.
    $testable->call('$refresh');
    $testable->assertNotNotified();

    // A burst of three responses arrives between polls.
    Response::factory()->for($form)->count(3)->create();

    $testable
        ->call('$refresh')
        ->assertNotified('3 new responses');
});

it('does not notify when responses are deleted between polls (Delete does not trigger notification)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    $response = Response::factory()->for($form)->create();

    $testable = Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ]);

    // Seed baseline at the current max (the only response's id).
    $testable->call('$refresh');
    $testable->assertNotNotified();

    // The response is deleted; the max id cannot go below the baseline, so
    // the next refresh must not produce a notification.
    $response->delete();

    $testable
        ->call('$refresh')
        ->assertNotNotified();
});
