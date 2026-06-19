<?php

use App\Exports\ResponseExport;
use App\Filament\Resources\FormResource;
use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Filament\Resources\FormResource\RelationManagers\ResponsesRelationManager;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use App\Models\ResponseValue;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Facades\Excel;

/*
|--------------------------------------------------------------------------
| Fase 4 — Export Action (Feature)
|--------------------------------------------------------------------------
| Covers the spec scenarios for the .xlsx export header action:
|  - Action factory shape (name, label, icon, view ability)
|  - Filename follows the convention (form-{slug}-responses-{Y-m-d}.xlsx)
|  - Owner can export from BOTH surfaces (RelationManager + EditForm)
|  - Non-owner is denied/hidden (FormPolicy view)
|  - Download produces a valid .xlsx (round-trip parse, RNF-61)
*/

it('exposes an export action factory named export with the documented label and icon', function () {
    $action = FormResource::exportResponsesAction();

    expect($action->getName())->toBe('export')
        ->and($action->getLabel())->toBe('Export to Excel')
        ->and($action->getIcon())->toBe('heroicon-o-arrow-down-tray');
});

it('builds the export filename from slug and current date (Filename follows convention)', function () {
    $form = Form::factory()->create(['slug' => 'customer-feedback']);
    Carbon::setTestNow('2026-06-19 12:00:00');

    expect(FormResource::exportFilename($form))
        ->toBe('form-customer-feedback-responses-2026-06-19.xlsx');

    Carbon::setTestNow();
});

it('allows the owner to export and denies a non-owner via the view ability (Cross-creator denied)', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $form = Form::factory()->for($owner)->create();

    $this->actingAs($owner);
    expect(FormResource::exportResponsesAction()->record($form)->getAuthorizationResponse()->allowed())->toBeTrue();

    $this->actingAs($other);
    expect(FormResource::exportResponsesAction()->record($form)->getAuthorizationResponse()->denied())->toBeTrue();
});

it('mounts the export action on the EditForm page header (Owner exports from Form Edit header)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();

    Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertActionVisible('export');
});

it('mounts the export action on the ResponsesRelationManager table header (Owner exports from responses header)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();

    Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ])
        ->assertTableHeaderActionsExistInOrder(['export']);
});

it('produces a downloadable .xlsx with the convention filename when called from the EditForm header (Click triggers immediate download)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create(['slug' => 'survey-x']);
    FormField::factory()->for($form)->create(['label' => 'Name', 'type' => 'text', 'sort_order' => 1]);
    $response = Response::factory()->for($form)->create([
        'metadata' => ['ip' => '203.0.113.1', 'user_agent' => 'UA'],
    ]);
    ResponseValue::factory()->for($response)->for($form->fields->first(), 'formField')->create(['value' => 'Jane']);

    Carbon::setTestNow('2026-06-19 09:30:00');

    Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->callAction('export')
        ->assertFileDownloaded(
            'form-survey-x-responses-2026-06-19.xlsx',
            null,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );

    Carbon::setTestNow();
});

it('produces a header-only xlsx when the form has no responses (Empty form)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create(['slug' => 'empty-form']);
    FormField::factory()->for($form)->create(['label' => 'Only Field', 'type' => 'text', 'sort_order' => 1]);

    Carbon::setTestNow('2026-06-19 09:30:00');

    $testable = Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->callAction('export');

    Carbon::setTestNow();

    $base64 = data_get($testable->effects, 'download.content');
    expect($base64)->not->toBeNull();

    $path = tempnam(sys_get_temp_dir(), 'xlsx-empty-').'.xlsx';
    file_put_contents($path, base64_decode($base64, true));

    $capture = new class implements ToArray {
        public array $rows = [];

        public function array(array $row): void
        {
            $this->rows[] = $row;
        }
    };
    Excel::import($capture, $path);

    // First row is the header; with no responses there is exactly one row.
    expect($capture->rows)->toHaveCount(1)
        ->and($capture->rows[0])->toBe([['#', 'Submitted at', 'IP', 'User agent', 'Only Field']]);

    @unlink($path);
});

it('round-trips the downloaded bytes as a parseable .xlsx file (RNF-61)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create(['slug' => 'rt-form']);
    FormField::factory()->for($form)->create(['label' => 'Email', 'type' => 'email', 'sort_order' => 1]);
    $response = Response::factory()->for($form)->create([
        'metadata' => ['ip' => '198.51.100.7', 'user_agent' => 'Test'],
    ]);
    ResponseValue::factory()->for($response)->for($form->fields->first(), 'formField')->create(['value' => 'jane@example.test']);

    $testable = Livewire::actingAs($user)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->callAction('export');

    $base64 = data_get($testable->effects, 'download.content');
    expect($base64)->not->toBeNull();

    $bytes = base64_decode($base64, true);
    $path = tempnam(sys_get_temp_dir(), 'xlsx-rt-').'.xlsx';
    file_put_contents($path, $bytes);

    // 1. The downloaded bytes start with the ZIP signature (PK\x03\x04) that
    //    every valid .xlsx file carries — proves it is a real .xlsx container.
    expect(substr($bytes, 0, 4))->toBe("PK\x03\x04");

    // 2. Re-parsing via the package's loader yields a non-empty array of
    //    sheets, proving the file is structurally a readable spreadsheet.
    $capture = new class implements ToArray {
        public array $rows = [];

        public function array(array $row): void
        {
            $this->rows[] = $row;
        }
    };
    Excel::import($capture, $path);

    expect($capture->rows)->not->toBeEmpty();

    @unlink($path);
});
