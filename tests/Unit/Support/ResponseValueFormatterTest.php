<?php

use App\Enums\FormFieldType;
use App\Support\ResponseValueFormatter;

/*
|--------------------------------------------------------------------------
| ResponseValueFormatter — per-type value rendering
|--------------------------------------------------------------------------
| The modal in the responses RelationManager calls this helper to render
| a stored value into a human-readable string for each field type. The
| formatter is the single source of truth for "how does this type display".
*/

it('renders a checkbox value as a comma-separated list (Checkbox comma-separated)', function () {
    $output = ResponseValueFormatter::format(
        FormFieldType::Checkbox,
        ['A', 'B', 'C'],
    );

    expect($output)->toBe('A, B, C');
});

it('renders a radio value using its option label when present (Radio/Select option label)', function () {
    $output = ResponseValueFormatter::format(
        FormFieldType::Radio,
        'yes',
        ['yes' => 'Yes please', 'no' => 'No thanks'],
    );

    expect($output)->toBe('Yes please');
});

it('falls back to the raw value when a radio/select key has no matching option (Missing option key falls back)', function () {
    $output = ResponseValueFormatter::format(
        FormFieldType::Select,
        'unknown',
        ['a' => 'Apple'],
    );

    expect($output)->toBe('unknown');
});

it('renders a default text-like value as-is (Text/email/number/date raw)', function () {
    expect(ResponseValueFormatter::format(FormFieldType::Text, 'hello'))->toBe('hello')
        ->and(ResponseValueFormatter::format(FormFieldType::Email, 'a@b.test'))->toBe('a@b.test')
        ->and(ResponseValueFormatter::format(FormFieldType::Number, '42'))->toBe('42')
        ->and(ResponseValueFormatter::format(FormFieldType::Date, '2026-06-01'))->toBe('2026-06-01')
        ->and(ResponseValueFormatter::format(FormFieldType::Textarea, 'multi line'))->toBe('multi line');
});
