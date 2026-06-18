<?php

use App\Enums\FormStatus;

it('defines exactly the four status values as a backed string enum', function () {
    expect(FormStatus::cases())
        ->toHaveCount(4)
        ->each->toBeInstanceOf(FormStatus::class);
});

it('maps each case to its lowercase string value', function (string $case, string $value) {
    expect(FormStatus::from($case)->value)->toBe($value)
        ->and(is_string(FormStatus::from($case)->value))->toBeTrue();
})->with([
    'draft' => ['draft', 'draft'],
    'published' => ['published', 'published'],
    'paused' => ['paused', 'paused'],
    'closed' => ['closed', 'closed'],
]);

it('can be instantiated from its string value (cast round-trip)', function () {
    expect(FormStatus::from('published'))->toBe(FormStatus::Published)
        ->and(FormStatus::from('closed'))->toBe(FormStatus::Closed);
});
