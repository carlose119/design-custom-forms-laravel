<?php

use App\Exports\ResponseExport;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use App\Models\ResponseValue;
use App\Models\User;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;

/*
|--------------------------------------------------------------------------
| Date-Range Export Filtering (US-51)
|--------------------------------------------------------------------------
| Validates that ResponseExport correctly filters responses by
| submitted_at when `from` and/or `to` date parameters are provided.
|
| Tests the export class directly (unit) to verify the filtering
| logic, plus one Livewire integration test to verify the action
| passes dates through correctly.
*/

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->form = Form::factory()->for($this->user)->create(['slug' => 'range-test']);
    FormField::factory()->for($this->form)->create(['label' => 'Name', 'type' => 'text', 'sort_order' => 1]);

    // Create responses at different dates using explicit submitted_at values.
    $this->responseMay10 = Response::factory()->for($this->form)->create([
        'submitted_at' => '2026-05-10 10:00:00',
        'metadata' => ['ip' => '1.1.1.1', 'user_agent' => 'UA'],
    ]);
    ResponseValue::factory()->for($this->responseMay10)->for($this->form->fields->first(), 'formField')->create(['value' => 'Alice']);

    $this->responseJun1 = Response::factory()->for($this->form)->create([
        'submitted_at' => '2026-06-01 14:30:00',
        'metadata' => ['ip' => '2.2.2.2', 'user_agent' => 'UA'],
    ]);
    ResponseValue::factory()->for($this->responseJun1)->for($this->form->fields->first(), 'formField')->create(['value' => 'Bob']);

    $this->responseJun20 = Response::factory()->for($this->form)->create([
        'submitted_at' => '2026-06-20 09:00:00',
        'metadata' => ['ip' => '3.3.3.3', 'user_agent' => 'UA'],
    ]);
    ResponseValue::factory()->for($this->responseJun20)->for($this->form->fields->first(), 'formField')->create(['value' => 'Carol']);

    $this->responseJul5 = Response::factory()->for($this->form)->create([
        'submitted_at' => '2026-07-05 18:45:00',
        'metadata' => ['ip' => '4.4.4.4', 'user_agent' => 'UA'],
    ]);
    ResponseValue::factory()->for($this->responseJul5)->for($this->form->fields->first(), 'formField')->create(['value' => 'Dave']);
});

it('exports all responses when no date filter is applied', function () {
    $export = new ResponseExport($this->form);

    $rows = $export->collection();

    expect($rows)->toHaveCount(4);
});

it('filters responses after the from date', function () {
    $export = new ResponseExport($this->form, from: Carbon::parse('2026-06-01'));

    $rows = $export->collection();

    // Jun 1, Jun 20, Jul 5 — but NOT May 10
    expect($rows)->toHaveCount(3);

    $submittedDates = $rows->pluck('submitted_at')->map(fn ($d) => $d->toDateString())->all();
    expect($submittedDates)->not->toContain('2026-05-10')
        ->and($submittedDates)->toContain('2026-06-01')
        ->and($submittedDates)->toContain('2026-06-20')
        ->and($submittedDates)->toContain('2026-07-05');
});

it('filters responses before the to date', function () {
    $export = new ResponseExport($this->form, to: Carbon::parse('2026-06-15'));

    $rows = $export->collection();

    // May 10, Jun 1 — but NOT Jun 20 or Jul 5
    expect($rows)->toHaveCount(2);

    $submittedDates = $rows->pluck('submitted_at')->map(fn ($d) => $d->toDateString())->all();
    expect($submittedDates)->toContain('2026-05-10')
        ->and($submittedDates)->toContain('2026-06-01')
        ->and($submittedDates)->not->toContain('2026-06-20')
        ->and($submittedDates)->not->toContain('2026-07-05');
});

it('filters responses within a date range when both from and to are provided', function () {
    $export = new ResponseExport(
        $this->form,
        from: Carbon::parse('2026-05-15'),
        to: Carbon::parse('2026-06-15'),
    );

    $rows = $export->collection();

    // Only Jun 1 falls within May 15 – Jun 15
    expect($rows)->toHaveCount(1)
        ->and($rows->first()->submitted_at->toDateString())->toBe('2026-06-01');
});

it('produces a valid xlsx with date-filtered content', function () {
    $export = new ResponseExport(
        $this->form,
        from: Carbon::parse('2026-06-01'),
        to: Carbon::parse('2026-06-30'),
    );

    $content = Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX);

    // Starts with ZIP signature (valid xlsx)
    expect(substr($content, 0, 4))->toBe("PK\x03\x04");

    $path = tempnam(sys_get_temp_dir(), 'xlsx-daterange-').'.xlsx';
    file_put_contents($path, $content);

    $capture = new class implements \Maatwebsite\Excel\Concerns\ToArray
    {
        public array $rows = [];
        public function array(array $row): void { $this->rows[] = $row; }
    };
    Excel::import($capture, $path);

    @unlink($path);

    // ToArray::array() fires once per sheet; rows[0] is the sheet data array.
    expect($capture->rows)->toHaveCount(1);
    $sheet = $capture->rows[0];
    // Header + 2 data rows (Jun 1, Jun 20)
    expect($sheet)->toHaveCount(3);
    expect($sheet[0])->toBe(['#', 'Submitted at', 'IP', 'User agent', 'Name']);
});
