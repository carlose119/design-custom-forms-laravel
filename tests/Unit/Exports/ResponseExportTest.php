<?php

use App\Enums\FormFieldType;
use App\Exports\ResponseExport;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use App\Models\ResponseValue;
use App\Support\ResponseValueFormatter;
use Illuminate\Support\Carbon;

/*
|--------------------------------------------------------------------------
| ResponseExport — headings + mapping per field type
|--------------------------------------------------------------------------
| These tests cover the spec scenarios for the .xlsx export class: the
| header row order (metadata prefix + field labels in display order) and the
| per-cell formatting that delegates to ResponseValueFormatter. The export
| class lives under App\Exports and the .xlsx file is built lazily by
| laravel-excel; the unit layer here asserts the data shape that the
| spreadsheet is generated from (headings + map()), not the binary file.
*/

it('returns a header row with the metadata prefix followed by field labels in sort_order (Headers match form fields in display order)', function () {
    $form = Form::factory()->create();

    // Intentionally out of insertion order to prove sort_order is honored.
    $third = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'label' => 'Comments',
        'sort_order' => 3,
    ]);
    $first = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Email,
        'label' => 'Email',
        'sort_order' => 1,
    ]);
    $second = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'label' => 'Name',
        'sort_order' => 2,
    ]);

    $headings = (new ResponseExport($form))->headings();

    expect($headings)->toBe([
        '#',
        'Submitted at',
        'IP',
        'User agent',
        'Email',
        'Name',
        'Comments',
    ]);
});

it('maps a response to a row whose metadata cells come first and whose field cells are formatted per type (Values match stored response data)', function () {
    $form = Form::factory()->create();

    $emailField = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Email,
        'label' => 'Email',
        'sort_order' => 1,
    ]);
    $nameField = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'label' => 'Name',
        'sort_order' => 2,
    ]);
    $radioField = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Radio,
        'label' => 'Rating',
        'sort_order' => 3,
        'options' => ['good' => 'Good', 'bad' => 'Bad'],
    ]);

    $submittedAt = Carbon::parse('2026-06-19 12:34:56');

    $response = Response::factory()->for($form)->create([
        'submitted_at' => $submittedAt,
        'metadata' => [
            'ip' => '203.0.113.7',
            'user_agent' => 'Mozilla/5.0 TestBrowser',
        ],
    ]);

    ResponseValue::factory()->create([
        'response_id' => $response->id,
        'form_field_id' => $emailField->id,
        'value' => 'jane@example.test',
    ]);
    ResponseValue::factory()->create([
        'response_id' => $response->id,
        'form_field_id' => $nameField->id,
        'value' => 'Jane Doe',
    ]);
    ResponseValue::factory()->create([
        'response_id' => $response->id,
        'form_field_id' => $radioField->id,
        'value' => 'good',
    ]);

    $row = (new ResponseExport($form))->map($response);

    expect($row)->toBe([
        $response->id,
        $submittedAt->toDateTimeString(),
        '203.0.113.7',
        'Mozilla/5.0 TestBrowser',
        'jane@example.test',
        'Jane Doe',
        'Good', // radio: option label resolved by ResponseValueFormatter
    ]);
});

it('renders a checkbox value as a comma-separated string in the mapped cell (Multi-value cell is comma-separated)', function () {
    $form = Form::factory()->create();

    $checkbox = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Checkbox,
        'label' => 'Interests',
        'sort_order' => 1,
    ]);

    $response = Response::factory()->for($form)->create();
    ResponseValue::factory()->checkbox()->create([
        'response_id' => $response->id,
        'form_field_id' => $checkbox->id,
    ]);

    $row = (new ResponseExport($form))->map($response);

    // The checkbox value is stored as a JSON array; ResponseValueFormatter
    // joins it with ', ' so the cell renders as a single comma-separated string.
    expect($row[4])->toBe('A, B')
        ->and($row[4])->toBe(ResponseValueFormatter::format(
            FormFieldType::Checkbox,
            ['A', 'B'],
        ));
});

it('renders a date value as-is in the mapped cell (Date field formatting)', function () {
    $form = Form::factory()->create();

    $date = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Date,
        'label' => 'Birthday',
        'sort_order' => 1,
    ]);

    $response = Response::factory()->for($form)->create();
    ResponseValue::factory()->create([
        'response_id' => $response->id,
        'form_field_id' => $date->id,
        'value' => '1990-04-12',
    ]);

    $row = (new ResponseExport($form))->map($response);

    expect($row[4])->toBe('1990-04-12');
});

it('places response id, submitted_at, ip and user_agent in the first four metadata columns (Metadata columns present)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'label' => 'Comment',
        'sort_order' => 1,
    ]);

    $response = Response::factory()->for($form)->create([
        'submitted_at' => Carbon::parse('2026-01-15 09:00:00'),
        'metadata' => [
            'ip' => '198.51.100.42',
            'user_agent' => 'curl/8.0',
        ],
    ]);
    ResponseValue::factory()->create([
        'response_id' => $response->id,
        'form_field_id' => $field->id,
        'value' => 'hello',
    ]);

    $row = (new ResponseExport($form))->map($response);

    expect($row[0])->toBe($response->id)
        ->and($row[1])->toBe('2026-01-15 09:00:00')
        ->and($row[2])->toBe('198.51.100.42')
        ->and($row[3])->toBe('curl/8.0')
        ->and($row[4])->toBe('hello');
});

it('returns an empty collection but keeps the header row correct for a form with no responses (Empty form)', function () {
    $form = Form::factory()->create();
    FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'label' => 'Only Field',
        'sort_order' => 1,
    ]);

    $export = new ResponseExport($form);

    expect($export->collection())->toHaveCount(0)
        ->and($export->headings())->toBe([
            '#',
            'Submitted at',
            'IP',
            'User agent',
            'Only Field',
        ]);
});

it('returns one row per response when the form has multiple responses (All responses included)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'label' => 'Comment',
        'sort_order' => 1,
    ]);

    Response::factory()->for($form)->count(3)->create();

    $rows = (new ResponseExport($form))->collection();

    expect($rows)->toHaveCount(3)
        ->and($rows->every(fn ($r) => $r instanceof Response))->toBeTrue();
});
