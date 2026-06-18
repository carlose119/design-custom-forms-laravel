<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Database-level cascade verification for the response data layer.
 *
 * These tests assert the FK `onDelete cascade` constraints directly against
 * the schema (design decision #9: DB-level cascade guarantee), so they rely on
 * raw DB inserts/deletes rather than Eloquent models. This keeps them green as
 * soon as the migrations exist, independent of the model layer.
 */
it('cascades on delete from forms to responses and response_values at the database level (Delete form cascades responses and values)', function () {
    $user = DB::table('users')->insertGetId([
        'name' => 'Creator',
        'email' => 'creator@example.test',
        'password' => 'hashed',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $formF = DB::table('forms')->insertGetId([
        'user_id' => $user,
        'title' => 'Form F',
        'slug' => 'slug-form-f-cascade',
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $formG = DB::table('forms')->insertGetId([
        'user_id' => $user,
        'title' => 'Form G',
        'slug' => 'slug-form-g-cascade',
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $fieldF = DB::table('form_fields')->insertGetId([
        'form_id' => $formF,
        'type' => 'text',
        'label' => 'F field',
        'key' => 'f-field',
        'is_required' => false,
        'sort_order' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $fieldG = DB::table('form_fields')->insertGetId([
        'form_id' => $formG,
        'type' => 'text',
        'label' => 'G field',
        'key' => 'g-field',
        'is_required' => false,
        'sort_order' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $responseF = DB::table('responses')->insertGetId([
        'form_id' => $formF,
        'submitted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $responseG = DB::table('responses')->insertGetId([
        'form_id' => $formG,
        'submitted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('response_values')->insert([
        'response_id' => $responseF,
        'form_field_id' => $fieldF,
        'value' => 'answer F',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('response_values')->insert([
        'response_id' => $responseG,
        'form_field_id' => $fieldG,
        'value' => 'answer G',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('forms')->where('id', $formF)->delete();

    expect(DB::table('responses')->where('form_id', $formF)->exists())->toBeFalse()
        ->and(DB::table('response_values')->where('response_id', $responseF)->exists())->toBeFalse()
        ->and(DB::table('responses')->where('form_id', $formG)->exists())->toBeTrue()
        ->and(DB::table('response_values')->where('response_id', $responseG)->exists())->toBeTrue();
});

it('cascades on delete from responses to response_values at the database level (Delete response cascades values)', function () {
    $user = DB::table('users')->insertGetId([
        'name' => 'Creator',
        'email' => 'creator2@example.test',
        'password' => 'hashed',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $form = DB::table('forms')->insertGetId([
        'user_id' => $user,
        'title' => 'Form',
        'slug' => 'slug-form-response-cascade',
        'status' => 'draft',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $field = DB::table('form_fields')->insertGetId([
        'form_id' => $form,
        'type' => 'text',
        'label' => 'Field',
        'key' => 'field',
        'is_required' => false,
        'sort_order' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $responseA = DB::table('responses')->insertGetId([
        'form_id' => $form,
        'submitted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $responseB = DB::table('responses')->insertGetId([
        'form_id' => $form,
        'submitted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('response_values')->insert([
        'response_id' => $responseA,
        'form_field_id' => $field,
        'value' => 'answer A',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('response_values')->insert([
        'response_id' => $responseB,
        'form_field_id' => $field,
        'value' => 'answer B',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('responses')->where('id', $responseA)->delete();

    expect(DB::table('response_values')->where('response_id', $responseA)->exists())->toBeFalse()
        ->and(DB::table('response_values')->where('response_id', $responseB)->exists())->toBeTrue()
        ->and(DB::table('responses')->where('id', $responseB)->exists())->toBeTrue();
});

it('creates the responses and response_values tables with the expected column set', function () {
    expect(Schema::hasTable('responses'))->toBeTrue()
        ->and(Schema::hasTable('response_values'))->toBeTrue();

    $responses = Schema::getColumnListing('responses');

    expect($responses)->toContain('id')
        ->and($responses)->toContain('form_id')
        ->and($responses)->toContain('submitted_at')
        ->and($responses)->toContain('metadata')
        ->and($responses)->toContain('created_at')
        ->and($responses)->toContain('updated_at');

    $values = Schema::getColumnListing('response_values');

    expect($values)->toContain('id')
        ->and($values)->toContain('response_id')
        ->and($values)->toContain('form_field_id')
        ->and($values)->toContain('value')
        ->and($values)->toContain('created_at')
        ->and($values)->toContain('updated_at');
});

it('declares the foreign key cascade constraints on responses and response_values', function () {
    $responsesCreate = collect(DB::select('SHOW CREATE TABLE responses'))->implode('Create Table');
    $valuesCreate = collect(DB::select('SHOW CREATE TABLE response_values'))->implode('Create Table');

    expect($responsesCreate)->toContain('form_id')
        ->and($responsesCreate)->toContain('CASCADE')
        ->and($valuesCreate)->toContain('response_id')
        ->and($valuesCreate)->toContain('form_field_id')
        ->and($valuesCreate)->toContain('CASCADE');
});
