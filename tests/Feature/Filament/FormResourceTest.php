<?php

use App\Enums\FormStatus;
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
                'record-' . $field->id => ['type' => 'email', 'label' => 'Email', 'is_required' => false],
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

it('does not expose publish, pause or close actions (Publish unavailable)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(ListForms::class)
        ->assertTableActionExists('edit', record: $form)
        ->assertTableActionExists('delete', record: $form)
        ->assertTableActionDoesNotExist('publish', record: $form)
        ->assertTableActionDoesNotExist('pause', record: $form)
        ->assertTableActionDoesNotExist('close', record: $form);
});
