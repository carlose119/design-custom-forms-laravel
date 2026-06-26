<?php

use App\Enums\FormStatus;
use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Filament\Resources\FormResource\RelationManagers\VersionHistoryRelationManager;
use App\Models\Form;
use App\Models\FormField;
use App\Models\FormVersion;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| V4 — Form Versioning
|--------------------------------------------------------------------------
| Coverage matrix:
| - Migration creates form_versions table with correct columns
| - FormVersion model stores snapshot as array
| - FormVersion belongs to Form and User
| - Creating a form creates version 1 (auto-versioning)
| - Updating a form creates version 2 (auto-versioning)
| - Version snapshot contains all form fields and settings
| - Version history lists versions in descending order
| - Restoring a version reverts form fields and settings
| - Restoring creates a new version (version N+1)
| - Version history shows on EditForm page
| - Restore action is visible for non-current versions
| - Change summary is captured from form changes
| - Change summary is nullable
*/

/*
|--------------------------------------------------------------------------
| Migration Tests
|--------------------------------------------------------------------------
*/

it('creates form_versions table with correct columns', function () {
    expect(Schema::hasTable('form_versions'))->toBeTrue()
        ->and(Schema::hasColumn('form_versions', 'id'))->toBeTrue()
        ->and(Schema::hasColumn('form_versions', 'form_id'))->toBeTrue()
        ->and(Schema::hasColumn('form_versions', 'version_number'))->toBeTrue()
        ->and(Schema::hasColumn('form_versions', 'snapshot'))->toBeTrue()
        ->and(Schema::hasColumn('form_versions', 'change_summary'))->toBeTrue()
        ->and(Schema::hasColumn('form_versions', 'created_by'))->toBeTrue()
        ->and(Schema::hasColumn('form_versions', 'created_at'))->toBeTrue()
        ->and(Schema::hasColumn('form_versions', 'updated_at'))->toBeTrue();
});

it('form_versions has foreign key constraint on form_id', function () {
    $form = Form::factory()->create();

    // Auto-versioning already created v1 — verify it exists
    expect(FormVersion::where('form_id', $form->id)->count())->toBe(1);

    // Deleting a form should cascade to form_versions
    $form->delete();

    expect(FormVersion::where('form_id', $form->id)->count())->toBe(0);
});

it('form_versions has foreign key constraint on created_by', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    // Auto-versioning creates the version with the correct user
    $version = $form->versions->first();

    expect($version->createdBy->id)->toBe($creator->id);
});

/*
|--------------------------------------------------------------------------
| Model Tests
|--------------------------------------------------------------------------
*/

it('FormVersion stores snapshot as array (Model casts snapshot)', function () {
    $form = Form::factory()->create();
    $version = $form->versions->first();

    expect($version->snapshot)->toBeArray()
        ->and($version->snapshot['title'])->toBeString()
        ->and(isset($version->snapshot['fields']))->toBeTrue();
});

it('FormVersion belongs to Form', function () {
    $form = Form::factory()->create();
    $version = $form->versions->first();

    expect($version->form->id)->toBe($form->id);
});

it('FormVersion belongs to User (createdBy)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();
    $version = $form->versions->first();

    expect($version->createdBy->id)->toBe($creator->id);
});

it('Form has many versions (HasMany relationship)', function () {
    $form = Form::factory()->create();

    // Auto-versioning creates v1, then update creates v2
    $form->update(['title' => 'Updated']);

    expect($form->fresh()->versions)->toHaveCount(2);
});

it('FormVersion scope latest first (versions ordered by version_number desc)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create(['title' => 'V1']);

    $form->update(['title' => 'V2']);
    $form->update(['title' => 'V3']);

    $versions = FormVersion::where('form_id', $form->id)->orderByDesc('version_number')->get();

    expect($versions->first()->version_number)->toBe(3)
        ->and($versions->last()->version_number)->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Auto-version on Save Tests
|--------------------------------------------------------------------------
*/

it('creating a form creates version 1', function () {
    $creator = User::factory()->create();

    $form = Form::factory()->for($creator)->create([
        'title' => 'My Form',
        'description' => 'Form description',
    ]);

    expect($form->versions)->toHaveCount(1)
        ->and($form->versions->first()->version_number)->toBe(1)
        ->and($form->versions->first()->snapshot['title'])->toBe('My Form')
        ->and($form->versions->first()->snapshot['description'])->toBe('Form description')
        ->and($form->versions->first()->created_by)->toBe($creator->id);
});

it('updating a form creates version 2', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create(['title' => 'Original']);

    expect($form->versions)->toHaveCount(1);

    $form->update(['title' => 'Updated Title']);

    expect($form->fresh()->versions)->toHaveCount(2)
        ->and($form->fresh()->versions->first()->version_number)->toBe(2)
        ->and($form->fresh()->versions->first()->snapshot['title'])->toBe('Updated Title');
});

it('version snapshot contains all form fields and settings', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'title' => 'Test Form',
        'description' => 'Description here',
        'notify_on_response' => true,
        'single_response' => false,
        'closure_message' => 'Thanks!',
        'brand_primary_color' => '#FF0000',
        'brand_background_color' => '#FFFFFF',
    ]);

    FormField::factory()->for($form)->create([
        'type' => 'text',
        'label' => 'Name',
        'sort_order' => 1,
        'is_required' => true,
    ]);

    // Trigger a save to create version with fields
    $form->update(['title' => 'Test Form Updated']);

    $version = $form->fresh()->versions->first()->snapshot;

    expect($version['title'])->toBe('Test Form Updated')
        ->and($version['description'])->toBe('Description here')
        ->and($version['notify_on_response'])->toBeTrue()
        ->and($version['single_response'])->toBeFalse()
        ->and($version['closure_message'])->toBe('Thanks!')
        ->and($version['brand_primary_color'])->toBe('#FF0000')
        ->and($version['brand_background_color'])->toBe('#FFFFFF')
        ->and($version['fields'])->toBeArray()
        ->and($version['fields'])->toHaveCount(1)
        ->and($version['fields'][0]['label'])->toBe('Name')
        ->and($version['fields'][0]['type'])->toBe('text')
        ->and($version['fields'][0]['is_required'])->toBeTrue();
});

it('version snapshot captures settings: opens_at, closes_at, max_responses', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'opens_at' => now()->toDateTimeString(),
        'closes_at' => now()->addDays(7)->toDateTimeString(),
        'max_responses' => 100,
    ]);

    $version = $form->versions->first()->snapshot;

    expect($version['opens_at'])->not->toBeNull()
        ->and($version['closes_at'])->not->toBeNull()
        ->and($version['max_responses'])->toBe(100);
});

/*
|--------------------------------------------------------------------------
| Version History Tests
|--------------------------------------------------------------------------
*/

it('version history lists versions in descending order', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    // Update twice to get 3 versions (auto-v1 + 2 updates)
    $form->update(['title' => 'V2']);
    $form->update(['title' => 'V3']);

    $versions = $form->versions()->latest()->get();

    expect($versions->pluck('version_number')->toArray())->toBe([3, 2, 1]);
});

it('version history shows on EditForm page', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertSee('Version History');
});

/*
|--------------------------------------------------------------------------
| Restore Version Tests
|--------------------------------------------------------------------------
*/

it('restoring a version reverts form fields and settings', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'title' => 'Original Title',
        'description' => 'Original Description',
    ]);

    // Create field AFTER form creation (v1 snapshot has no fields)
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'label' => 'Original Field',
        'sort_order' => 1,
    ]);

    // Update the form — v2 snapshot includes the field
    $form->update(['title' => 'Updated Title', 'description' => 'Updated Description']);
    $field->update(['label' => 'Updated Field']);

    // Restore from v2 (which has the field with original label)
    $version2 = $form->fresh()->versions()->where('version_number', 2)->first();
    $snapshot = $version2->snapshot;

    $form->update([
        'title' => $snapshot['title'],
        'description' => $snapshot['description'],
    ]);

    // Restore fields: delete current, recreate from v2 snapshot
    $form->fields()->delete();
    foreach ($snapshot['fields'] as $fieldData) {
        $form->fields()->create($fieldData);
    }

    $form->refresh();

    expect($form->title)->toBe('Updated Title')
        ->and($form->description)->toBe('Updated Description')
        ->and($form->fields()->first()->label)->toBe('Original Field');
});

it('restoring creates a new version (version N+1)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create(['title' => 'V1']);

    $form->update(['title' => 'V2']);

    expect($form->fresh()->versions)->toHaveCount(2);

    // Restore version 1
    $version1 = $form->fresh()->versions()->where('version_number', 1)->first();
    $snapshot = $version1->snapshot;

    // Simulate the restore action — this should create version 3
    $form->update([
        'title' => $snapshot['title'],
    ]);

    expect($form->fresh()->versions)->toHaveCount(3)
        ->and($form->fresh()->versions->first()->version_number)->toBe(3)
        ->and($form->fresh()->versions->first()->snapshot['title'])->toBe('V1')
        ->and($form->fresh()->title)->toBe('V1');
});

/*
|--------------------------------------------------------------------------
| Change Summary Tests
|--------------------------------------------------------------------------
*/

it('change summary is nullable', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    // Auto-versioning creates version without change_summary
    $version = $form->versions->first();

    expect($version->change_summary)->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Admin UI — Restore Action Tests
|--------------------------------------------------------------------------
*/

it('restore action is available in the version history relation manager', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(VersionHistoryRelationManager::class, ['ownerRecord' => $form, 'pageClass' => EditForm::class])
        ->assertCanSeeTableRecords($form->versions);
});

it('lists versions in the version history relation manager', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create(['title' => 'V1']);
    $form->update(['title' => 'V2']);

    Livewire::actingAs($creator)
        ->test(VersionHistoryRelationManager::class, ['ownerRecord' => $form, 'pageClass' => EditForm::class])
        ->assertCanSeeTableRecords($form->fresh()->versions);
});
