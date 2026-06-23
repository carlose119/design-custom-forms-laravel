<?php

use App\Enums\FormStatus;
use App\Filament\Resources\FormResource;
use App\Filament\Resources\FormResource\Pages\CreateForm;
use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Filament\Resources\FormResource\Pages\ListForms;
use App\Models\Form;
use App\Models\FormField;
use App\Models\User;
use Livewire\Livewire;

it('lists only the authenticated creator own forms (Lists own only)', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $aForm = Form::factory()->for($a)->create(['title' => 'A form']);
    $bForm = Form::factory()->for($b)->create(['title' => 'B form']);

    Livewire::actingAs($a)
        ->test(ListForms::class)
        ->assertCanSeeTableRecords([$aForm])
        ->assertCanNotSeeTableRecords([$bForm]);
});

it('sets the creator as owner when creating a form with fields (Create sets owner)', function () {
    $creator = User::factory()->create();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'My Survey',
            'description' => 'A short description',
            'fields' => [
                ['type' => 'text', 'label' => 'Name', 'is_required' => true],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $form = Form::where('title', 'My Survey')->first();

    expect($form)->not->toBeNull()
        ->and($form->user_id)->toBe($creator->id)
        ->and($form->status)->toBe(FormStatus::Draft)
        ->and($form->slug)->toHaveLength(20)
        ->and($form->fields)->toHaveCount(1)
        ->and($form->fields->first()->label)->toBe('Name')
        ->and($form->fields->first()->type->value)->toBe('text');
});

it('denies a creator access to another creator form (Cross-creator denied)', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $bForm = Form::factory()->for($b)->create();

    $response = $this->actingAs($a)->get("/admin/forms/{$bForm->id}/edit");

    expect($response->status())->toBeIn([403, 404]);
});

it('updates a form and its fields on edit, preserving the field id (Form Resource CRUD edit)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create(['title' => 'Old title']);
    $field = FormField::factory()->for($form)->create(['label' => 'Old', 'type' => 'text', 'sort_order' => 1]);

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->fillForm([
            'title' => 'New title',
            'fields' => [
                'record-'.$field->id => ['type' => 'email', 'label' => 'Email', 'is_required' => false],
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($form->fresh()->title)->toBe('New title')
        ->and($form->fresh()->fields)->toHaveCount(1)
        ->and($form->fresh()->fields->first()->label)->toBe('Email')
        ->and($form->fresh()->fields->first()->type->value)->toBe('email')
        ->and($form->fresh()->fields->first()->id)->toBe($field->id);
});

it('duplicates a form with a fresh slug, draft status and matching fields (Copy with new slug; Fields match)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create(['title' => 'Source']);
    FormField::factory()->for($form)->create(['label' => 'Name', 'sort_order' => 1]);
    FormField::factory()->for($form)->create(['label' => 'Email', 'sort_order' => 2]);

    Livewire::actingAs($creator)
        ->test(ListForms::class)
        ->callTableAction('duplicate', $form)
        ->assertHasNoTableActionErrors();

    $copy = Form::where('user_id', $creator->id)->where('id', '!=', $form->id)->first();

    expect($copy)->not->toBeNull()
        ->and($copy->slug)->not->toBe($form->slug)
        ->and($copy->slug)->toHaveLength(20)
        ->and($copy->status)->toBe(FormStatus::Draft)
        ->and($copy->fields)->toHaveCount(2)
        ->and($form->fresh()->fields)->toHaveCount(2);
});

it('cascades field deletion when a form is deleted and leaves other forms intact (Delete Cascade; Cascades fields)', function () {
    $creator = User::factory()->create();
    $f = Form::factory()->for($creator)->create(['title' => 'F']);
    $g = Form::factory()->for($creator)->create(['title' => 'G']);
    FormField::factory()->for($f)->count(2)->create(['sort_order' => 1]);
    $gField = FormField::factory()->for($g)->create(['sort_order' => 1]);

    Livewire::actingAs($creator)
        ->test(ListForms::class)
        ->callTableAction('delete', $f)
        ->assertHasNoTableActionErrors();

    expect(Form::find($f->id))->toBeNull()
        ->and(FormField::where('form_id', $f->id)->count())->toBe(0)
        ->and(Form::find($g->id))->not->toBeNull()
        ->and($gField->fresh())->not->toBeNull();
});

it('accepts up to 50 fields on a form (50th accepted)', function () {
    $creator = User::factory()->create();

    $fields = array_map(
        fn (int $i) => ['type' => 'text', 'label' => "Field $i", 'is_required' => false],
        range(1, 50),
    );

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm(['title' => 'Cap 50', 'fields' => $fields])
        ->call('create')
        ->assertHasNoFormErrors();

    $form = Form::where('title', 'Cap 50')->first();

    expect($form)->not->toBeNull()
        ->and($form->fields()->count())->toBe(50);
});

it('rejects the 51st field on a form (51st rejected)', function () {
    $creator = User::factory()->create();

    $fields = array_map(
        fn (int $i) => ['type' => 'text', 'label' => "Field $i", 'is_required' => false],
        range(1, 51),
    );

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm(['title' => 'Cap 51', 'fields' => $fields])
        ->call('create')
        ->assertHasFormErrors();

    expect(Form::where('title', 'Cap 51')->count())->toBe(0);
});

it('rejects an unsupported field type (Invalid rejected)', function () {
    $creator = User::factory()->create();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'Bad type',
            'fields' => [
                ['type' => 'bogus', 'label' => 'X', 'is_required' => false],
            ],
        ])
        ->call('create')
        ->assertHasFormErrors();

    expect(Form::where('title', 'Bad type')->count())->toBe(0);
});

/*
|--------------------------------------------------------------------------
| Fase 2 — Status actions on the Form Resource (publish / pause / close)
|--------------------------------------------------------------------------
| The actions reuse the `update` ability and are gated by status. Publish
| is also disabled when the form has zero fields; publishing a 0-field form
| through the action is rejected.
*/

it('exposes a visible and enabled publish row action on a draft form with at least one field (Publish available with field guard)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();
    FormField::factory()->for($form)->create();

    Livewire::actingAs($creator)
        ->test(ListForms::class)
        ->assertTableActionVisible('publish', record: $form)
        ->assertTableActionEnabled('publish', record: $form)
        ->assertTableActionHidden('pause', record: $form)
        ->assertTableActionHidden('close', record: $form);
});

it('invokes Form::publish() when the publish row action is called', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();
    FormField::factory()->for($form)->create();

    Livewire::actingAs($creator)
        ->test(ListForms::class)
        ->callTableAction('publish', $form)
        ->assertHasNoTableActionErrors();

    expect($form->fresh()->status)->toBe(FormStatus::Published);
});

it('disables the publish row action when the draft form has zero fields', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(ListForms::class)
        ->assertTableActionVisible('publish', record: $form)
        ->assertTableActionDisabled('publish', record: $form);
});

it('rejects the publish row action when the draft form has zero fields (Publish rejected with zero fields)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    // A 0-field form: the action is disabled (so the user cannot click it).
    // Calling it through the framework is a no-op and the form stays draft.
    Livewire::actingAs($creator)
        ->test(ListForms::class)
        ->callTableAction('publish', $form)
        ->assertHasNoTableActionErrors();

    expect($form->fresh()->status)->toBe(FormStatus::Draft);
});

it('exposes pause and close row actions on a published form and hides publish (Pause and re-publish; Close and re-open)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();
    FormField::factory()->for($form)->create();
    $form->publish();

    Livewire::actingAs($creator)
        ->test(ListForms::class)
        ->assertTableActionVisible('pause', record: $form)
        ->assertTableActionVisible('close', record: $form)
        ->assertTableActionHidden('publish', record: $form);
});

it('invokes Form::pause() when the pause row action is called', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();
    FormField::factory()->for($form)->create();
    $form->publish();

    Livewire::actingAs($creator)
        ->test(ListForms::class)
        ->callTableAction('pause', $form)
        ->assertHasNoTableActionErrors();

    expect($form->fresh()->status)->toBe(FormStatus::Paused);
});

it('invokes Form::close() when the close row action is called', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();
    FormField::factory()->for($form)->create();
    $form->publish();

    Livewire::actingAs($creator)
        ->test(ListForms::class)
        ->callTableAction('close', $form)
        ->assertHasNoTableActionErrors();

    expect($form->fresh()->status)->toBe(FormStatus::Closed);
});

it('hides pause and close row actions on a draft form (Invalid transition rejected)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(ListForms::class)
        ->assertTableActionHidden('pause', record: $form)
        ->assertTableActionHidden('close', record: $form);
});

it('hides publish/pause/close row actions on a form owned by another creator (reuses update ability)', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $form = Form::factory()->for($owner)->create();
    FormField::factory()->for($form)->create();

    // The table query is scoped to the authenticated creator, so cross-creator
    // records are not present in the table; the policy is enforced at the
    // action level via ->authorize('update'). We verify the action's
    // authorization response is denied for non-owners and allowed for owners.
    $this->actingAs($other);
    expect(FormResource::publishAction()->record($form)->getAuthorizationResponse()->denied())->toBeTrue()
        ->and(FormResource::pauseAction()->record($form)->getAuthorizationResponse()->denied())->toBeTrue()
        ->and(FormResource::closeAction()->record($form)->getAuthorizationResponse()->denied())->toBeTrue();

    $this->actingAs($owner);
    expect(FormResource::publishAction()->record($form)->getAuthorizationResponse()->allowed())->toBeTrue()
        ->and(FormResource::pauseAction()->record($form)->getAuthorizationResponse()->allowed())->toBeTrue()
        ->and(FormResource::closeAction()->record($form)->getAuthorizationResponse()->allowed())->toBeTrue();
});

it('rejects the no-op publish row action on an already published form (No-op transition rejected)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();
    FormField::factory()->for($form)->create();
    $form->publish();

    // The publish action is hidden for a form that is already published, so
    // the no-op transition is impossible to trigger through the UI. The
    // status stays `published` because the action is not available.
    Livewire::actingAs($creator)
        ->test(ListForms::class)
        ->assertTableActionHidden('publish', record: $form);

    expect($form->fresh()->status)->toBe(FormStatus::Published);
});

/*
|--------------------------------------------------------------------------
| V1.1 — Creator Availability settings (vigencia + cupo)
|--------------------------------------------------------------------------
| The admin form gains an Availability section with opens_at, closes_at
| and max_responses. Null values must be accepted (Fase 1 default).
| Cross-field validation: closes_at must be on or after opens_at.
*/

it('renders the Availability section with opens_at, closes_at, and max_responses on edit (Availability renders)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertSchemaComponentExists('opens_at')
        ->assertSchemaComponentExists('closes_at')
        ->assertSchemaComponentExists('max_responses');
});

it('persists opens_at, closes_at, and max_responses on save (Availability persists)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->fillForm([
            'title' => $form->title,
            'opens_at' => '2026-07-01 09:00:00',
            'closes_at' => '2026-07-15 18:00:00',
            'max_responses' => 50,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $fresh = $form->fresh();

    expect($fresh->opens_at?->format('Y-m-d H:i:s'))->toBe('2026-07-01 09:00:00')
        ->and($fresh->closes_at?->format('Y-m-d H:i:s'))->toBe('2026-07-15 18:00:00')
        ->and($fresh->max_responses)->toBe(50);
});

it('accepts null opens_at, closes_at, and max_responses on save (Availability nullable)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->fillForm([
            'title' => $form->title,
            'opens_at' => null,
            'closes_at' => null,
            'max_responses' => null,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $fresh = $form->fresh();

    expect($fresh->opens_at)->toBeNull()
        ->and($fresh->closes_at)->toBeNull()
        ->and($fresh->max_responses)->toBeNull();
});

it('rejects closes_at strictly before opens_at with an error on closes_at (Cross-field: closes_at < opens_at)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->fillForm([
            'title' => $form->title,
            'opens_at' => '2026-07-15 09:00:00',
            'closes_at' => '2026-07-10 09:00:00',
        ])
        ->call('save')
        ->assertHasFormErrors(['closes_at']);

    // The form was not persisted (defensive — Filament already rejects it).
    expect($form->fresh()->closes_at)->toBeNull();
});

it('accepts closes_at equal to opens_at (Cross-field: closes_at == opens_at allowed)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->fillForm([
            'title' => $form->title,
            'opens_at' => '2026-07-15 09:00:00',
            'closes_at' => '2026-07-15 09:00:00',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $fresh = $form->fresh();

    expect($fresh->opens_at?->format('Y-m-d H:i:s'))->toBe('2026-07-15 09:00:00')
        ->and($fresh->closes_at?->format('Y-m-d H:i:s'))->toBe('2026-07-15 09:00:00');
});

it('accepts only opens_at set (no closes_at) (Cross-field: opens_at alone accepted)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->fillForm([
            'title' => $form->title,
            'opens_at' => '2026-07-15 09:00:00',
            'closes_at' => null,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($form->fresh()->opens_at?->format('Y-m-d H:i:s'))->toBe('2026-07-15 09:00:00')
        ->and($form->fresh()->closes_at)->toBeNull();
});

it('renders the Availability section on the Create form (Availability on create)', function () {
    $creator = User::factory()->create();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->assertSchemaComponentExists('opens_at')
        ->assertSchemaComponentExists('closes_at')
        ->assertSchemaComponentExists('max_responses');
});

it('persists Availability values on Create (Availability persists on create)', function () {
    $creator = User::factory()->create();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'With availability',
            'fields' => [
                ['type' => 'text', 'label' => 'Name', 'is_required' => true],
            ],
            'opens_at' => '2026-07-01 09:00:00',
            'closes_at' => '2026-07-15 18:00:00',
            'max_responses' => 100,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $form = Form::where('title', 'With availability')->first();

    expect($form)->not->toBeNull()
        ->and($form->opens_at?->format('Y-m-d H:i:s'))->toBe('2026-07-01 09:00:00')
        ->and($form->closes_at?->format('Y-m-d H:i:s'))->toBe('2026-07-15 18:00:00')
        ->and($form->max_responses)->toBe(100);
});
