<?php

use App\Filament\Resources\FormResource;
use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use App\Models\ResponseValue;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| CSV Export (US-52) — Feature Tests
|--------------------------------------------------------------------------
| Validates the CSV export option alongside the existing Excel export:
| - Action factory shape (name, label, icon, view ability)
| - Filename follows convention (form-{slug}-responses-{Y-m-d}.csv)
| - CSV output is valid and parseable
| - Headers match the Excel export (metadata prefix + field labels)
| - Data rows contain correct values
| - Empty form produces header-only CSV
| - Owner can export; non-owner is denied
*/

it('exposes a csv export action named exportCsv with the correct label and icon', function () {
    $action = FormResource::exportCsvAction();

    expect($action->getName())->toBe('exportCsv')
        ->and($action->getLabel())->toBe('Export to CSV')
        ->and($action->getIcon())->toBe('heroicon-o-arrow-down-tray');
});

it('builds the csv export filename from slug and current date', function () {
    $form = Form::factory()->create(['slug' => 'customer-feedback']);
    Carbon::setTestNow('2026-06-24 12:00:00');

    expect(FormResource::exportCsvFilename($form))
        ->toBe('form-customer-feedback-responses-2026-06-24.csv');

    Carbon::setTestNow();
});

it('allows the owner to csv export and denies a non-owner via the view ability', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $form = Form::factory()->for($owner)->create();

    $this->actingAs($owner);
    expect(FormResource::exportCsvAction()->record($form)->getAuthorizationResponse()->allowed())->toBeTrue();

    $this->actingAs($other);
    expect(FormResource::exportCsvAction()->record($form)->getAuthorizationResponse()->denied())->toBeTrue();
});

it('mounts the csv export action on the EditForm page header', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();

    Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertActionVisible('exportCsv');
});

it('produces a valid CSV file with correct headers when called from EditForm', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create(['slug' => 'csv-test']);
    FormField::factory()->for($form)->create(['label' => 'Name', 'type' => 'text', 'sort_order' => 1]);
    FormField::factory()->for($form)->create(['label' => 'Email', 'type' => 'email', 'sort_order' => 2]);
    $response = Response::factory()->for($form)->create([
        'submitted_at' => '2026-06-24 10:00:00',
        'metadata' => ['ip' => '10.0.0.1', 'user_agent' => 'TestAgent'],
    ]);
    ResponseValue::factory()->for($response)->for($form->fields->first(), 'formField')->create(['value' => 'Alice']);
    ResponseValue::factory()->for($response)->for($form->fields->skip(1)->first(), 'formField')->create(['value' => 'alice@test.com']);

    Carbon::setTestNow('2026-06-24 12:00:00');

    $testable = Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->callAction('exportCsv');

    Carbon::setTestNow();

    $base64 = data_get($testable->effects, 'download.content');
    expect($base64)->not->toBeNull();

    $csvContent = base64_decode($base64, true);
    $lines = array_map('str_getcsv', explode("\n", trim($csvContent)));

    // Header row: metadata prefix + field labels
    expect($lines[0])->toBe(['#', 'Submitted at', 'IP', 'User agent', 'Name', 'Email']);

    // Data row
    expect($lines[1][4])->toBe('Alice')
        ->and($lines[1][5])->toBe('alice@test.com');
});

it('produces a header-only CSV when the form has no responses', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create(['slug' => 'empty-csv']);
    FormField::factory()->for($form)->create(['label' => 'Only Field', 'type' => 'text', 'sort_order' => 1]);

    Carbon::setTestNow('2026-06-24 12:00:00');

    $testable = Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->callAction('exportCsv');

    Carbon::setTestNow();

    $base64 = data_get($testable->effects, 'download.content');
    expect($base64)->not->toBeNull();

    $csvContent = base64_decode($base64, true);
    $lines = array_map('str_getcsv', explode("\n", trim($csvContent)));

    // Only header row, no data rows
    expect($lines)->toHaveCount(1)
        ->and($lines[0])->toBe(['#', 'Submitted at', 'IP', 'User agent', 'Only Field']);
});

it('includes correct data rows in the CSV export', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create(['slug' => 'data-csv']);
    $nameField = FormField::factory()->for($form)->create(['label' => 'Name', 'type' => 'text', 'sort_order' => 1]);

    $r1 = Response::factory()->for($form)->create([
        'submitted_at' => '2026-06-20 08:00:00',
        'metadata' => ['ip' => '1.1.1.1', 'user_agent' => 'UA1'],
    ]);
    ResponseValue::factory()->for($r1)->for($nameField, 'formField')->create(['value' => 'Bob']);

    $r2 = Response::factory()->for($form)->create([
        'submitted_at' => '2026-06-21 09:00:00',
        'metadata' => ['ip' => '2.2.2.2', 'user_agent' => 'UA2'],
    ]);
    ResponseValue::factory()->for($r2)->for($nameField, 'formField')->create(['value' => 'Carol']);

    Carbon::setTestNow('2026-06-24 12:00:00');

    $testable = Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->callAction('exportCsv');

    Carbon::setTestNow();

    $base64 = data_get($testable->effects, 'download.content');
    $csvContent = base64_decode($base64, true);
    $lines = array_map('str_getcsv', explode("\n", trim($csvContent)));

    // Header + 2 data rows
    expect($lines)->toHaveCount(3);

    // First data row
    expect($lines[1][4])->toBe('Bob');

    // Second data row
    expect($lines[2][4])->toBe('Carol');
});

it('applies date range filtering to CSV export', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create(['slug' => 'range-csv']);
    $field = FormField::factory()->for($form)->create(['label' => 'Name', 'type' => 'text', 'sort_order' => 1]);

    $r1 = Response::factory()->for($form)->create([
        'submitted_at' => '2026-05-10 10:00:00',
        'metadata' => ['ip' => '1.1.1.1', 'user_agent' => 'UA'],
    ]);
    ResponseValue::factory()->for($r1)->for($field, 'formField')->create(['value' => 'Alice']);

    $r2 = Response::factory()->for($form)->create([
        'submitted_at' => '2026-06-15 14:00:00',
        'metadata' => ['ip' => '2.2.2.2', 'user_agent' => 'UA'],
    ]);
    ResponseValue::factory()->for($r2)->for($field, 'formField')->create(['value' => 'Bob']);

    $r3 = Response::factory()->for($form)->create([
        'submitted_at' => '2026-07-01 09:00:00',
        'metadata' => ['ip' => '3.3.3.3', 'user_agent' => 'UA'],
    ]);
    ResponseValue::factory()->for($r3)->for($field, 'formField')->create(['value' => 'Carol']);

    Carbon::setTestNow('2026-06-24 12:00:00');

    $testable = Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->callAction('exportCsv', ['from' => '2026-06-01', 'to' => '2026-06-30']);

    Carbon::setTestNow();

    $base64 = data_get($testable->effects, 'download.content');
    $csvContent = base64_decode($base64, true);
    $lines = array_map('str_getcsv', explode("\n", trim($csvContent)));

    // Header + 1 data row (only Jun 15)
    expect($lines)->toHaveCount(2)
        ->and($lines[1][4])->toBe('Bob');
});
