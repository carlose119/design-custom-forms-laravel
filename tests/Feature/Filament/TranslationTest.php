<?php

use App\Enums\FormStatus;
use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Livewire\Public\PublicForm;
use App\Models\Form;
use App\Models\FormField;
use App\Models\FormTranslation;
use App\Models\FormFieldTranslation;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| V4 — Multi-language Forms
|--------------------------------------------------------------------------
| Tests cover: migrations, models, public form locale detection, blade
| language switcher, admin UI translation repeater, and fallback logic.
*/

beforeEach(function () {
    session()->forget('form_locale');
});

/*
|--------------------------------------------------------------------------
| Migration Tests
|--------------------------------------------------------------------------
*/

it('creates form_translations table with correct columns (form_translations schema)', function () {
    expect(Schema::hasTable('form_translations'))->toBeTrue()
        ->and(Schema::hasColumn('form_translations', 'form_id'))->toBeTrue()
        ->and(Schema::hasColumn('form_translations', 'locale'))->toBeTrue()
        ->and(Schema::hasColumn('form_translations', 'title'))->toBeTrue()
        ->and(Schema::hasColumn('form_translations', 'description'))->toBeTrue()
        ->and(Schema::hasColumn('form_translations', 'created_at'))->toBeTrue()
        ->and(Schema::hasColumn('form_translations', 'updated_at'))->toBeTrue();
});

it('creates form_field_translations table with correct columns (form_field_translations schema)', function () {
    expect(Schema::hasTable('form_field_translations'))->toBeTrue()
        ->and(Schema::hasColumn('form_field_translations', 'form_field_id'))->toBeTrue()
        ->and(Schema::hasColumn('form_field_translations', 'locale'))->toBeTrue()
        ->and(Schema::hasColumn('form_field_translations', 'label'))->toBeTrue()
        ->and(Schema::hasColumn('form_field_translations', 'help_text'))->toBeTrue()
        ->and(Schema::hasColumn('form_field_translations', 'created_at'))->toBeTrue()
        ->and(Schema::hasColumn('form_field_translations', 'updated_at'))->toBeTrue();
});

it('enforces unique index on (form_id, locale) in form_translations (Unique form+locale)', function () {
    $form = Form::factory()->create();

    FormTranslation::create([
        'form_id' => $form->id,
        'locale' => 'en',
        'title' => 'English Title',
    ]);

    // Second translation for same locale should fail
    expect(fn () => FormTranslation::create([
        'form_id' => $form->id,
        'locale' => 'en',
        'title' => 'Duplicate',
    ]))->toThrow(\Illuminate\Database\QueryException::class);
});

it('enforces unique index on (form_field_id, locale) in form_field_translations (Unique field+locale)', function () {
    $field = FormField::factory()->create();

    FormFieldTranslation::create([
        'form_field_id' => $field->id,
        'locale' => 'en',
        'label' => 'Name',
    ]);

    expect(fn () => FormFieldTranslation::create([
        'form_field_id' => $field->id,
        'locale' => 'en',
        'label' => 'Duplicate',
    ]))->toThrow(\Illuminate\Database\QueryException::class);
});

/*
|--------------------------------------------------------------------------
| Model Tests
|--------------------------------------------------------------------------
*/

it('FormTranslation stores locale, title, and description (Model stores attributes)', function () {
    $form = Form::factory()->create();

    $translation = FormTranslation::create([
        'form_id' => $form->id,
        'locale' => 'en',
        'title' => 'Contact Form',
        'description' => 'Please fill in your details.',
    ]);

    expect($translation->locale)->toBe('en')
        ->and($translation->title)->toBe('Contact Form')
        ->and($translation->description)->toBe('Please fill in your details.')
        ->and($translation->form_id)->toBe($form->id);
});

it('FormFieldTranslation stores locale, label, and help_text (Model stores attributes)', function () {
    $field = FormField::factory()->create();

    $translation = FormFieldTranslation::create([
        'form_field_id' => $field->id,
        'locale' => 'en',
        'label' => 'Email address',
        'help_text' => 'We will never share your email.',
    ]);

    expect($translation->locale)->toBe('en')
        ->and($translation->label)->toBe('Email address')
        ->and($translation->help_text)->toBe('We will never share your email.')
        ->and($translation->form_field_id)->toBe($field->id);
});

it('FormTranslation belongs to Form (Relationship works)', function () {
    $form = Form::factory()->create();
    $translation = FormTranslation::create([
        'form_id' => $form->id,
        'locale' => 'en',
        'title' => 'Test',
    ]);

    expect($translation->form->id)->toBe($form->id);
});

it('FormFieldTranslation belongs to FormField (Relationship works)', function () {
    $field = FormField::factory()->create();
    $translation = FormFieldTranslation::create([
        'form_field_id' => $field->id,
        'locale' => 'en',
        'label' => 'Name',
    ]);

    expect($translation->formField->id)->toBe($field->id);
});

it('Form has many translations (HasMany relationship)', function () {
    $form = Form::factory()->create();
    FormTranslation::create(['form_id' => $form->id, 'locale' => 'en', 'title' => 'EN']);
    FormTranslation::create(['form_id' => $form->id, 'locale' => 'pt', 'title' => 'PT']);

    expect($form->translations)->toHaveCount(2);
});

it('FormField has many translations (HasMany relationship)', function () {
    $field = FormField::factory()->create();
    FormFieldTranslation::create(['form_field_id' => $field->id, 'locale' => 'en', 'label' => 'EN']);
    FormFieldTranslation::create(['form_field_id' => $field->id, 'locale' => 'pt', 'label' => 'PT']);

    expect($field->translations)->toHaveCount(2);
});

it('Form can have multiple translations across locales (es, en, pt)', function () {
    $form = Form::factory()->create(['title' => 'Formulario de contacto']);
    FormTranslation::create(['form_id' => $form->id, 'locale' => 'en', 'title' => 'Contact Form']);
    FormTranslation::create(['form_id' => $form->id, 'locale' => 'pt', 'title' => 'Formulário de contato']);

    expect($form->translations)->toHaveCount(2)
        ->and($form->translations->firstWhere('locale', 'en')->title)->toBe('Contact Form')
        ->and($form->translations->firstWhere('locale', 'pt')->title)->toBe('Formulário de contato');
});

/*
|--------------------------------------------------------------------------
| Public Form — Locale Detection & Rendering
|--------------------------------------------------------------------------
*/

it('renders public form in default locale (Spanish) with no translations (Default locale renders)', function () {
    $form = Form::factory()->create([
        'title' => 'Formulario de contacto',
        'description' => 'Por favor completá el formulario.',
        'status' => FormStatus::Published,
    ]);
    FormField::factory()->for($form)->create([
        'type' => 'text',
        'label' => 'Tu nombre',
        'help_text' => 'Ingresá tu nombre completo.',
        'is_required' => true,
        'sort_order' => 1,
    ]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug, 'locale' => 'es'])
        ->assertSee('Formulario de contacto')
        ->assertSee('Por favor completá el formulario.')
        ->assertSee('Tu nombre')
        ->assertSee('Ingresá tu nombre completo.')
        ->assertDontSeeHtml('data-testid="language-switcher"');
});

it('renders form in English when ?locale=en and translation exists (English locale renders)', function () {
    $form = Form::factory()->create([
        'title' => 'Formulario de contacto',
        'description' => 'Por favor completá el formulario.',
        'status' => FormStatus::Published,
    ]);
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'label' => 'Tu nombre',
        'help_text' => 'Ingresá tu nombre completo.',
        'is_required' => true,
        'sort_order' => 1,
    ]);

    FormTranslation::create([
        'form_id' => $form->id,
        'locale' => 'en',
        'title' => 'Contact Form',
        'description' => 'Please fill in the form.',
    ]);
    FormFieldTranslation::create([
        'form_field_id' => $field->id,
        'locale' => 'en',
        'label' => 'Your name',
        'help_text' => 'Enter your full name.',
    ]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug, 'locale' => 'en'])
        ->assertSee('Contact Form')
        ->assertSee('Please fill in the form.')
        ->assertSee('Your name')
        ->assertSee('Enter your full name.')
        ->assertDontSee('Formulario de contacto')
        ->assertDontSee('Tu nombre');
});

it('falls back to default when translation is missing (Fallback to default)', function () {
    $form = Form::factory()->create([
        'title' => 'Formulario de contacto',
        'status' => FormStatus::Published,
    ]);
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'label' => 'Tu nombre',
        'is_required' => true,
        'sort_order' => 1,
    ]);

    // Add English translation for form but NOT for the field
    FormTranslation::create([
        'form_id' => $form->id,
        'locale' => 'en',
        'title' => 'Contact Form',
    ]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug, 'locale' => 'en'])
        ->assertSee('Contact Form')
        ->assertSee('Tu nombre') // falls back to default for untranslated field
        ->assertDontSee('Formulario de contacto');
});

it('shows language switcher when translations exist (Switcher visible)', function () {
    $form = Form::factory()->create([
        'title' => 'Formulario',
        'status' => FormStatus::Published,
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Nombre', 'sort_order' => 1]);
    FormTranslation::create(['form_id' => $form->id, 'locale' => 'en', 'title' => 'Form']);

    Livewire::test(PublicForm::class, ['slug' => $form->slug, 'locale' => 'es'])
        ->assertSeeHtml('data-testid="language-switcher"');
});

it('hides language switcher when no translations exist (Switcher hidden)', function () {
    $form = Form::factory()->create([
        'title' => 'Formulario',
        'status' => FormStatus::Published,
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Nombre', 'sort_order' => 1]);

    Livewire::test(PublicForm::class, ['slug' => $form->slug, 'locale' => 'es'])
        ->assertDontSeeHtml('data-testid="language-switcher"');
});

it('language switcher shows available locales (Switcher shows locales)', function () {
    $form = Form::factory()->create([
        'title' => 'Formulario',
        'status' => FormStatus::Published,
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Nombre', 'sort_order' => 1]);
    FormTranslation::create(['form_id' => $form->id, 'locale' => 'en', 'title' => 'Form']);
    FormTranslation::create(['form_id' => $form->id, 'locale' => 'pt', 'title' => 'Formulário']);

    Livewire::test(PublicForm::class, ['slug' => $form->slug, 'locale' => 'es'])
        ->assertSee('ES')
        ->assertSee('EN')
        ->assertSee('PT');
});

it('changes locale via switchLocale and re-renders (Locale change re-renders)', function () {
    $form = Form::factory()->create([
        'title' => 'Formulario',
        'status' => FormStatus::Published,
    ]);
    $field = FormField::factory()->for($form)->create([
        'type' => 'text',
        'label' => 'Nombre',
        'sort_order' => 1,
    ]);
    FormTranslation::create(['form_id' => $form->id, 'locale' => 'en', 'title' => 'Form']);
    FormFieldTranslation::create(['form_field_id' => $field->id, 'locale' => 'en', 'label' => 'Name']);

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->call('switchLocale', 'es')
        ->assertSee('Formulario')
        ->assertDontSee('Form')
        ->call('switchLocale', 'en')
        ->assertSee('Form')
        ->assertSee('Name')
        ->assertDontSee('Formulario');
});

/*
|--------------------------------------------------------------------------
| Admin UI — Translation Repeater
|--------------------------------------------------------------------------
*/

it('renders translation section on edit form (Admin renders translations)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertSchemaComponentExists('translations');
});

it('persists translations via admin repeater (Translations persist via admin)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();
    $field = FormField::factory()->for($form)->create(['label' => 'Nombre', 'type' => 'text', 'sort_order' => 1]);

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->fillForm([
            'title' => $form->title,
            'translations' => [
                [
                    'locale' => 'en',
                    'title' => 'Contact Form',
                    'description' => 'Please fill in.',
                    'field_translations' => [
                        [
                            'form_field_id' => $field->id,
                            'label' => 'Name',
                            'help_text' => 'Enter your name.',
                        ],
                    ],
                ],
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $translation = FormTranslation::where('form_id', $form->id)->where('locale', 'en')->first();
    expect($translation)->not->toBeNull()
        ->and($translation->title)->toBe('Contact Form')
        ->and($translation->description)->toBe('Please fill in.');

    $fieldTranslation = FormFieldTranslation::where('form_field_id', $field->id)->where('locale', 'en')->first();
    expect($fieldTranslation)->not->toBeNull()
        ->and($fieldTranslation->label)->toBe('Name')
        ->and($fieldTranslation->help_text)->toBe('Enter your name.');
});
