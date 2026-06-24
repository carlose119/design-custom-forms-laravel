<?php

use App\Enums\FormStatus;
use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Livewire\Public\PublicForm;
use App\Models\Form;
use App\Models\FormField;
use App\Models\User;
use Livewire\Livewire;

it('renders the branding fields on the Settings section (Branding fields render)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertSchemaComponentExists('brand_primary_color')
        ->assertSchemaComponentExists('brand_background_color')
        ->assertSchemaComponentExists('brand_logo_url');
});

it('persists brand primary color via admin (Primary color persists)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->fillForm([
            'title' => $form->title,
            'brand_primary_color' => '#3B82F6',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($form->fresh()->brand_primary_color)->toBe('#3B82F6');
});

it('persists brand background color via admin (Background color persists)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->fillForm([
            'title' => $form->title,
            'brand_background_color' => '#F3F4F6',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($form->fresh()->brand_background_color)->toBe('#F3F4F6');
});

it('persists brand logo url via admin (Logo URL persists)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->fillForm([
            'title' => $form->title,
            'brand_logo_url' => 'https://example.com/logo.png',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($form->fresh()->brand_logo_url)->toBe('https://example.com/logo.png');
});

it('renders custom primary color on public form (Custom primary color renders)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Published,
        'brand_primary_color' => '#EF4444',
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSee('#EF4444')
        ->assertSee('--form-primary-color');
});

it('renders custom background color on public form (Custom background color renders)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Published,
        'brand_background_color' => '#1F2937',
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSee('#1F2937')
        ->assertSee('--form-bg-color');
});

it('shows logo on public form when brand_logo_url is set (Logo shown when set)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Published,
        'brand_logo_url' => 'https://example.com/logo.png',
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSee('https://example.com/logo.png')
        ->assertSee('brand-logo');
});

it('does not show logo when brand_logo_url is null (No logo when null)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Published,
        'brand_logo_url' => null,
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertDontSee('brand-logo');
});

it('uses default colors when brand settings are null (Default colors fallback)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Published,
        'brand_primary_color' => null,
        'brand_background_color' => null,
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSee('--form-primary-color: #3B82F6')
        ->assertSee('--form-bg-color: #FFFFFF');
});

it('accepts null brand values on save (Brand values nullable)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'brand_primary_color' => '#EF4444',
        'brand_background_color' => '#1F2937',
        'brand_logo_url' => 'https://example.com/logo.png',
    ]);

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->fillForm([
            'title' => $form->title,
            'brand_primary_color' => null,
            'brand_background_color' => null,
            'brand_logo_url' => null,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($form->fresh()->brand_primary_color)->toBeNull();
    expect($form->fresh()->brand_background_color)->toBeNull();
    expect($form->fresh()->brand_logo_url)->toBeNull();
});
