<?php

use App\Enums\FormFieldType;

it('defines exactly the eight MVP field types as a backed string enum', function () {
    expect(FormFieldType::cases())
        ->toHaveCount(8)
        ->each->toBeInstanceOf(FormFieldType::class);
});

it('maps each case to its lowercase string value', function (string $case, string $value) {
    expect(FormFieldType::from($case)->value)->toBe($value);
})->with([
    'text' => ['text', 'text'],
    'textarea' => ['textarea', 'textarea'],
    'email' => ['email', 'email'],
    'number' => ['number', 'number'],
    'radio' => ['radio', 'radio'],
    'checkbox' => ['checkbox', 'checkbox'],
    'select' => ['select', 'select'],
    'date' => ['date', 'date'],
]);

it('reports hasOptions true only for radio, checkbox and select', function (string $case, bool $hasOptions) {
    expect(FormFieldType::from($case)->hasOptions())->toBe($hasOptions);
})->with([
    'text' => ['text', false],
    'textarea' => ['textarea', false],
    'email' => ['email', false],
    'number' => ['number', false],
    'radio' => ['radio', true],
    'checkbox' => ['checkbox', true],
    'select' => ['select', true],
    'date' => ['date', false],
]);

it('can be instantiated from its string value (cast round-trip)', function () {
    expect(FormFieldType::from('select'))->toBe(FormFieldType::Select)
        ->and(FormFieldType::from('date'))->toBe(FormFieldType::Date);
});

it('resolves whether a type value supports options from its string value', function (string $value, bool $supportsOptions) {
    expect(FormFieldType::hasOptionsFromValue($value))->toBe($supportsOptions);
})->with([
    'text' => ['text', false],
    'textarea' => ['textarea', false],
    'email' => ['email', false],
    'number' => ['number', false],
    'radio' => ['radio', true],
    'checkbox' => ['checkbox', true],
    'select' => ['select', true],
    'date' => ['date', false],
]);

it('returns false for an unknown or null type value', function () {
    expect(FormFieldType::hasOptionsFromValue(null))->toBeFalse()
        ->and(FormFieldType::hasOptionsFromValue('bogus'))->toBeFalse();
});
