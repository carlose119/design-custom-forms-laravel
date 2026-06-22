<?php

use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Filament\Resources\FormResource\Pages\ListForms;
use App\Filament\Resources\FormResource\RelationManagers\ResponsesRelationManager;
use App\Models\Form;
use App\Models\Response;
use App\Models\User;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Fase 4 — Realtime poll on the responses table (Feature)
|--------------------------------------------------------------------------
| Covers the spec scenarios for the 10s visibility-gated poll on the
| `ResponsesRelationManager` table:
|  - The table HTML carries a `wire:poll` directive with 10s interval.
|  - The directive includes the `visible` modifier (tab-hidden = silent).
|  - A new response is visible after the Livewire component re-renders
|    (i.e., the poll triggers a re-query).
|  - Other pages (Form list, Edit form header) do not carry the poll.
*/

it('renders the responses table with a wire:poll.10s.visible directive (Poll active on responses table)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();
    Response::factory()->for($form)->create();

    $html = Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ])
        ->html();

    expect($html)
        ->toContain('wire:poll.10s.visible');
});

it('shows a newly created response after a refresh tick (New response appears without manual reload)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create();

    $first = Response::factory()->for($form)->create();
    $second = Response::factory()->for($form)->create();

    $testable = Livewire::actingAs($user)
        ->test(ResponsesRelationManager::class, [
            'ownerRecord' => $form,
            'pageClass' => EditForm::class,
        ])
        ->assertCanSeeTableRecords([$first, $second]);

    // After creating a new response in the database, refreshing the Livewire
    // component (which is what the poll triggers server-side) must surface it
    // without any other interaction.
    $third = Response::factory()->for($form)->create();

    $testable
        ->call('$refresh')
        ->assertCanSeeTableRecords([$third]);
});

it('does not emit the poll directive on the Form list page (Poll not active on other pages)', function () {
    $user = User::factory()->create();
    Form::factory()->for($user)->create();

    $listHtml = Livewire::actingAs($user)
        ->test(ListForms::class)
        ->html();

    // The Form list does not host the responses table; it must not carry the
    // poll directive. Scoping the poll to the RelationManager keeps the
    // background tab silent everywhere else by construction.
    expect($listHtml)
        ->not->toContain('wire:poll');
});
