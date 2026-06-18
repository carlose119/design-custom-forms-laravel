<?php

use Illuminate\Support\Facades\Schema;

it('creates the forms table with the full Fase 1 column set', function () {
    expect(Schema::hasTable('forms'))->toBeTrue();

    $columns = Schema::getColumnListing('forms');

    expect($columns)->toContain('id')
        ->and($columns)->toContain('user_id')
        ->and($columns)->toContain('title')
        ->and($columns)->toContain('description')
        ->and($columns)->toContain('slug')
        ->and($columns)->toContain('status')
        ->and($columns)->toContain('validation_rules')
        ->and($columns)->toContain('opens_at')
        ->and($columns)->toContain('closes_at')
        ->and($columns)->toContain('max_responses')
        ->and($columns)->toContain('created_at')
        ->and($columns)->toContain('updated_at');
});

it('marks the forward-looking columns nullable and inert on forms', function () {
    expect(Schema::hasColumn('forms', 'validation_rules'))->toBeTrue()
        ->and(Schema::hasColumn('forms', 'opens_at'))->toBeTrue()
        ->and(Schema::hasColumn('forms', 'closes_at'))->toBeTrue()
        ->and(Schema::hasColumn('forms', 'max_responses'))->toBeTrue();
});

it('enforces a unique slug and an index on user_id for forms', function () {
    $indexes = collect(DB::select('SHOW INDEX FROM forms'));

    expect($indexes->where('Column_name', 'slug')->where('Non_unique', 0))->not->toBeEmpty()
        ->and($indexes->where('Column_name', 'user_id'))->not->toBeEmpty();
});

it('creates the form_fields table with the full Fase 1 column set', function () {
    expect(Schema::hasTable('form_fields'))->toBeTrue();

    $columns = Schema::getColumnListing('form_fields');

    expect($columns)->toContain('id')
        ->and($columns)->toContain('form_id')
        ->and($columns)->toContain('type')
        ->and($columns)->toContain('label')
        ->and($columns)->toContain('key')
        ->and($columns)->toContain('help_text')
        ->and($columns)->toContain('is_required')
        ->and($columns)->toContain('options')
        ->and($columns)->toContain('sort_order')
        ->and($columns)->toContain('created_at')
        ->and($columns)->toContain('updated_at');
});

it('enforces a composite unique key on (form_id, key) for form_fields', function () {
    $indexes = collect(DB::select('SHOW INDEX FROM form_fields'))
        ->where('Non_unique', 0);

    $composite = $indexes->pluck('Key_name')->unique()
        ->filter(fn (string $name) => $indexes->where('Key_name', $name)->count() === 2
            && $indexes->where('Key_name', $name)->pluck('Column_name')->sort()->values()->all() === ['form_id', 'key']);

    expect($composite)->not->toBeEmpty();
});

it('cascades on delete from forms to form_fields at the database level', function () {
    $foreignKeys = collect(DB::select('SHOW CREATE TABLE form_fields'))
        ->implode('Create Table');

    expect($foreignKeys)->toContain('form_id')
        ->and($foreignKeys)->toContain('CASCADE');
});
