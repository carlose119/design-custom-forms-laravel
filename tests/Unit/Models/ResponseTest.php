<?php

use App\Enums\FormFieldType;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use App\Models\ResponseValue;
use Illuminate\Support\Carbon;

it('belongs to a form and is persisted with the form id (Response Model)', function () {
    $form = Form::factory()->create();

    $response = new Response();
    $response->form_id = $form->id;
    $response->submitted_at = now();
    $response->save();

    expect($response->form->is($form))->toBeTrue()
        ->and($response->form_id)->toBe($form->id);
});

it('casts metadata to an array and persists IP and user agent (Response persisted with metadata; Metadata persists IP and user agent)', function () {
    $form = Form::factory()->create();

    $response = new Response();
    $response->form_id = $form->id;
    $response->submitted_at = now();
    $response->metadata = ['ip' => '203.0.113.7', 'user_agent' => 'Mozilla/5.0 TestBrowser'];
    $response->save();

    $reloaded = Response::find($response->id);

    expect($reloaded->metadata)->toBeArray()
        ->and($reloaded->metadata)->toBe(['ip' => '203.0.113.7', 'user_agent' => 'Mozilla/5.0 TestBrowser']);
});

it('casts submitted_at to a datetime (Response persisted with metadata)', function () {
    $form = Form::factory()->create();
    $when = now();

    $response = new Response();
    $response->form_id = $form->id;
    $response->submitted_at = $when;
    $response->save();

    $reloaded = Response::find($response->id);

    expect($reloaded->submitted_at)->toBeInstanceOf(Carbon::class)
        ->and($reloaded->submitted_at->toDateTimeString())->toBe($when->toDateTimeString());
});

it('has many response values ordered by creation (ResponseValue Model)', function () {
    $form = Form::factory()->create();
    // Pin the type to Text so the ResponseValue accessor never tries to
    // json_decode plain string values. The factory randomizes `type` across
    // all FormFieldType cases, and when it lands on Checkbox the
    // getValueAttribute() accessor json_decodes the stored value, which
    // returns null for non-JSON strings and breaks the order assertion.
    $field = FormField::factory()->for($form)->create(['type' => FormFieldType::Text]);

    $response = new Response();
    $response->form_id = $form->id;
    $response->submitted_at = now();
    $response->save();

    $first = new ResponseValue();
    $first->response_id = $response->id;
    $first->form_field_id = $field->id;
    $first->value = 'first';
    $first->save();

    $second = new ResponseValue();
    $second->response_id = $response->id;
    $second->form_field_id = $field->id;
    $second->value = 'second';
    $second->save();

    $values = $response->fresh()->values;

    expect($values)->toHaveCount(2)
        ->and($values->every(fn ($v) => $v instanceof ResponseValue))->toBeTrue()
        ->and($values->pluck('value')->all())->toBe(['first', 'second']);
});

it('allows a null metadata and submitted_at to persist', function () {
    $form = Form::factory()->create();

    $response = new Response();
    $response->form_id = $form->id;
    $response->save();

    $reloaded = Response::find($response->id);

    expect($reloaded->metadata)->toBeNull()
        ->and($reloaded->submitted_at)->toBeNull();
});

it('factory produces a persistable response with metadata and submitted_at', function () {
    $form = Form::factory()->create();
    $response = Response::factory()->for($form)->create();

    expect($response->exists)->toBeTrue()
        ->and(Response::find($response->id))->not->toBeNull()
        ->and($response->submitted_at)->not->toBeNull()
        ->and($response->metadata)->toBeArray();
});
