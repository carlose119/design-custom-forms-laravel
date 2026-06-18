<?php

use App\Enums\FormFieldType;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use App\Models\ResponseValue;

it('belongs to a response and a form field and is persisted with both ids (Value linked to response and field)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create();

    $response = new Response();
    $response->form_id = $form->id;
    $response->submitted_at = now();
    $response->save();

    $value = new ResponseValue();
    $value->response_id = $response->id;
    $value->form_field_id = $field->id;
    $value->value = 'an answer';
    $value->save();

    expect($value->response->is($response))->toBeTrue()
        ->and($value->formField->is($field))->toBeTrue()
        ->and($value->response_id)->toBe($response->id)
        ->and($value->form_field_id)->toBe($field->id);
});

it('stores a text value as a plain string and round-trips it', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create(['type' => FormFieldType::Text]);

    $response = new Response();
    $response->form_id = $form->id;
    $response->submitted_at = now();
    $response->save();

    $value = new ResponseValue();
    $value->response_id = $response->id;
    $value->form_field_id = $field->id;
    $value->value = 'plain text answer';
    $value->save();

    $reloaded = ResponseValue::find($value->id);

    expect($reloaded->value)->toBe('plain text answer')
        ->and($reloaded->getRawOriginal('value'))->toBe('plain text answer');
});

it('stores a checkbox value as a JSON array string and round-trips to the same array (Checkbox stored as JSON array)', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create(['type' => FormFieldType::Checkbox]);

    $response = new Response();
    $response->form_id = $form->id;
    $response->submitted_at = now();
    $response->save();

    $value = new ResponseValue();
    $value->response_id = $response->id;
    $value->form_field_id = $field->id;
    $value->value = ['A', 'B'];
    $value->save();

    $reloaded = ResponseValue::find($value->id);

    expect($reloaded->getRawOriginal('value'))->toBe('["A","B"]')
        ->and($reloaded->value)->toBe(['A', 'B']);
});

it('round-trips a checkbox value with a single selected option', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create(['type' => FormFieldType::Checkbox]);

    $response = new Response();
    $response->form_id = $form->id;
    $response->submitted_at = now();
    $response->save();

    $value = new ResponseValue();
    $value->response_id = $response->id;
    $value->form_field_id = $field->id;
    $value->value = ['only'];
    $value->save();

    expect($value->fresh()->value)->toBe(['only']);
});

it('allows a null value to persist', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create();

    $response = new Response();
    $response->form_id = $form->id;
    $response->submitted_at = now();
    $response->save();

    $value = new ResponseValue();
    $value->response_id = $response->id;
    $value->form_field_id = $field->id;
    $value->value = null;
    $value->save();

    expect($value->fresh()->value)->toBeNull();
});

it('factory produces a persistable response value with its relations', function () {
    $value = ResponseValue::factory()->create();

    expect($value->exists)->toBeTrue()
        ->and(ResponseValue::find($value->id))->not->toBeNull()
        ->and($value->response)->not->toBeNull()
        ->and($value->formField)->not->toBeNull();
});

it('factory checkbox state stores a JSON array value bound to a checkbox field', function () {
    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create(['type' => FormFieldType::Checkbox]);
    $response = Response::factory()->for($form)->create();

    $value = ResponseValue::factory()->for($response)->create([
        'form_field_id' => $field->id,
        'value' => ['A', 'B'],
    ]);

    expect($value->fresh()->value)->toBe(['A', 'B']);
});
