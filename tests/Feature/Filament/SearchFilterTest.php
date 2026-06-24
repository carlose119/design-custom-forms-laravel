<?php

use App\Enums\FormFieldType;
use App\Enums\FormStatus;
use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Filament\Resources\FormResource\Pages\ListForms;
use App\Filament\Resources\FormResource\RelationManagers\ResponsesRelationManager;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use App\Models\ResponseValue;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| V1.1 — Search & Filters (US-33)
|--------------------------------------------------------------------------
*/

it('filters forms by status in FormResource list', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $draft = Form::factory()->for($user)->create(['status' => FormStatus::Draft]);
    $published = Form::factory()->for($user)->create(['status' => FormStatus::Published]);

    Livewire::actingAs($user)
        ->test(ListForms::class)
        ->assertCanSeeTableRecords([$draft, $published])
        ->filterTable('status', FormStatus::Published->value)
        ->assertCanSeeTableRecords([$published])
        ->assertCanNotSeeTableRecords([$draft]);
});

it('searches response values in ResponsesRelationManager', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $form = Form::factory()->for($user)->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::Text,
        'key' => 'name',
        'is_required' => true,
        'sort_order' => 1,
    ]);
    $form->publish();

    $response1 = Response::factory()->create(['form_id' => $form->id, 'submitted_at' => now()]);
    ResponseValue::create(['response_id' => $response1->id, 'form_field_id' => $field->id, 'value' => 'John Doe']);

    $response2 = Response::factory()->create(['form_id' => $form->id, 'submitted_at' => now()]);
    ResponseValue::create(['response_id' => $response2->id, 'form_field_id' => $field->id, 'value' => 'Jane Smith']);

    Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ])
        ->assertCanSeeTableRecords([$response1, $response2])
        ->searchTable('John')
        ->assertCanSeeTableRecords([$response1])
        ->assertCanNotSeeTableRecords([$response2]);
});

it('filters responses by date range', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $form = Form::factory()->for($user)->create();
    FormField::factory()->for($form)->create(['type' => FormFieldType::Text, 'key' => 'name', 'sort_order' => 1]);
    $form->publish();

    $old = Response::factory()->create(['form_id' => $form->id, 'submitted_at' => Carbon::parse('2026-06-01')]);
    $recent = Response::factory()->create(['form_id' => $form->id, 'submitted_at' => Carbon::parse('2026-06-24')]);

    Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ])
        ->assertCanSeeTableRecords([$old, $recent])
        ->filterTable('submitted_at', [
            'submitted_from' => '2026-06-15',
            'submitted_until' => '2026-06-30',
        ])
        ->assertCanSeeTableRecords([$recent])
        ->assertCanNotSeeTableRecords([$old]);
});

it('searches are scoped to the current form', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);

    $formA = Form::factory()->for($user)->create();
    $fieldA = FormField::factory()->for($formA)->create(['type' => FormFieldType::Text, 'key' => 'name', 'sort_order' => 1]);
    $formA->publish();

    $formB = Form::factory()->for($user)->create();
    $fieldB = FormField::factory()->for($formB)->create(['type' => FormFieldType::Text, 'key' => 'name', 'sort_order' => 1]);
    $formB->publish();

    $respA = Response::factory()->create(['form_id' => $formA->id, 'submitted_at' => now()]);
    ResponseValue::create(['response_id' => $respA->id, 'form_field_id' => $fieldA->id, 'value' => 'Alice']);

    $respB = Response::factory()->create(['form_id' => $formB->id, 'submitted_at' => now()]);
    ResponseValue::create(['response_id' => $respB->id, 'form_field_id' => $fieldB->id, 'value' => 'Alice']);

    Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $formA,
            'pageClass' => EditForm::class,
        ])
        ->searchTable('Alice')
        ->assertCanSeeTableRecords([$respA])
        ->assertCanNotSeeTableRecords([$respB]);
});
