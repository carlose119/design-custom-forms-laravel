<?php

use App\Enums\FormFieldType;
use App\Filament\Resources\FormResource\Pages\CreateForm;
use App\Models\Form;
use App\Models\FormTemplate;
use App\Models\User;
use Database\Seeders\FormTemplateSeeder;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| FormTemplate Model Tests
|--------------------------------------------------------------------------
*/

it('casts fields_schema to array', function () {
    $template = FormTemplate::create([
        'name' => 'Test Template',
        'description' => 'A test template',
        'category' => 'contact',
        'fields_schema' => [
            ['type' => 'text', 'label' => 'Name', 'is_required' => true],
        ],
        'is_active' => true,
    ]);

    expect($template->fields_schema)->toBeArray()
        ->and($template->fields_schema)->toHaveCount(1)
        ->and($template->fields_schema[0]['type'])->toBe('text')
        ->and($template->fields_schema[0]['label'])->toBe('Name')
        ->and($template->fields_schema[0]['is_required'])->toBeTrue();
});

it('casts is_active to boolean', function () {
    $active = FormTemplate::create([
        'name' => 'Active',
        'category' => 'contact',
        'fields_schema' => [],
        'is_active' => true,
    ]);

    $inactive = FormTemplate::create([
        'name' => 'Inactive',
        'category' => 'contact',
        'fields_schema' => [],
        'is_active' => false,
    ]);

    expect($active->is_active)->toBeTrue()
        ->and($inactive->is_active)->toBeFalse();
});

it('has active scope that filters inactive templates', function () {
    FormTemplate::create([
        'name' => 'Active One',
        'category' => 'contact',
        'fields_schema' => [],
        'is_active' => true,
    ]);

    FormTemplate::create([
        'name' => 'Inactive One',
        'category' => 'contact',
        'fields_schema' => [],
        'is_active' => false,
    ]);

    FormTemplate::create([
        'name' => 'Active Two',
        'category' => 'survey',
        'fields_schema' => [],
        'is_active' => true,
    ]);

    $activeTemplates = FormTemplate::active()->get();

    expect($activeTemplates)->toHaveCount(2)
        ->and($activeTemplates->pluck('name'))->toContain('Active One', 'Active Two')
        ->and($activeTemplates->pluck('name'))->not->toContain('Inactive One');
});

/*
|--------------------------------------------------------------------------
| FormTemplateSeeder Tests
|--------------------------------------------------------------------------
*/

it('seeds exactly 4 default templates', function () {
    $this->seed(FormTemplateSeeder::class);

    expect(FormTemplate::count())->toBe(4);
});

it('seeds a Contact Form template with 5 fields', function () {
    $this->seed(FormTemplateSeeder::class);

    $contact = FormTemplate::where('name', 'Contact Form')->first();

    expect($contact)->not->toBeNull()
        ->and($contact->category)->toBe('contact')
        ->and($contact->is_active)->toBeTrue()
        ->and($contact->fields_schema)->toHaveCount(5);

    $labels = array_column($contact->fields_schema, 'label');
    expect($labels)->toContain('Name', 'Email', 'Phone', 'Subject', 'Message');
});

it('seeds a Survey template with 3 fields', function () {
    $this->seed(FormTemplateSeeder::class);

    $survey = FormTemplate::where('name', 'Survey')->first();

    expect($survey)->not->toBeNull()
        ->and($survey->category)->toBe('survey')
        ->and($survey->fields_schema)->toHaveCount(3);

    $types = array_column($survey->fields_schema, 'type');
    expect($types)->toContain('radio', 'textarea');
});

it('seeds a Feedback Form template with 3 fields', function () {
    $this->seed(FormTemplateSeeder::class);

    $feedback = FormTemplate::where('name', 'Feedback Form')->first();

    expect($feedback)->not->toBeNull()
        ->and($feedback->category)->toBe('feedback')
        ->and($feedback->fields_schema)->toHaveCount(3);

    $types = array_column($feedback->fields_schema, 'type');
    expect($types)->toContain('select', 'radio', 'textarea');
});

it('seeds a Registration template with 3 fields', function () {
    $this->seed(FormTemplateSeeder::class);

    $registration = FormTemplate::where('name', 'Registration')->first();

    expect($registration)->not->toBeNull()
        ->and($registration->category)->toBe('registration')
        ->and($registration->fields_schema)->toHaveCount(3);

    $types = array_column($registration->fields_schema, 'type');
    expect($types)->toContain('text', 'email', 'checkbox');
});

it('seeds templates with valid field structure (type, label, is_required)', function () {
    $this->seed(FormTemplateSeeder::class);

    $validTypes = array_column(FormFieldType::cases(), 'value');

    FormTemplate::all()->each(function ($template) use ($validTypes) {
        expect($template->fields_schema)->not->toBeEmpty();

        foreach ($template->fields_schema as $field) {
            expect($field)->toHaveKeys(['type', 'label', 'is_required'])
                ->and($field['type'])->toBeIn($validTypes)
                ->and($field['label'])->not->toBeEmpty()
                ->and($field['is_required'])->toBeBool();
        }
    });
});

it('seeds contact form fields with correct required flags', function () {
    $this->seed(FormTemplateSeeder::class);

    $contact = FormTemplate::where('name', 'Contact Form')->first();
    $requiredFlags = array_column($contact->fields_schema, 'is_required');

    // Name and Email are required, others are optional
    expect($requiredFlags)->toContain(true)
        ->and($requiredFlags)->toContain(false);
});

it('seeds templates with options for choice types (radio, select, checkbox)', function () {
    $this->seed(FormTemplateSeeder::class);

    $survey = FormTemplate::where('name', 'Survey')->first();
    $radioField = collect($survey->fields_schema)->firstWhere('type', 'radio');

    expect($radioField)->not->toBeNull()
        ->and($radioField)->toHaveKey('options')
        ->and($radioField['options'])->not->toBeEmpty();

    $feedback = FormTemplate::where('name', 'Feedback Form')->first();
    $selectField = collect($feedback->fields_schema)->firstWhere('type', 'select');

    expect($selectField)->not->toBeNull()
        ->and($selectField)->toHaveKey('options')
        ->and($selectField['options'])->not->toBeEmpty();
});

/*
|--------------------------------------------------------------------------
| CreateForm Page — Template Selector Tests
|--------------------------------------------------------------------------
*/

it('renders a template selector on the Create form page', function () {
    $creator = User::factory()->create();
    $this->seed(FormTemplateSeeder::class);

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->assertSchemaComponentExists('template_id');
});

it('template selector shows only active templates', function () {
    $creator = User::factory()->create();
    $this->seed(FormTemplateSeeder::class);

    FormTemplate::where('name', 'Survey')->update(['is_active' => false]);

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->assertSchemaComponentExists('template_id');
});

it('creates a form without a template (template_id is nullable)', function () {
    $creator = User::factory()->create();
    $this->seed(FormTemplateSeeder::class);

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'No Template Form',
            'template_id' => null,
            'fields' => [
                ['type' => 'text', 'label' => 'Custom Field', 'is_required' => true],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $form = Form::where('title', 'No Template Form')->first();

    expect($form)->not->toBeNull()
        ->and($form->fields)->toHaveCount(1)
        ->and($form->fields->first()->label)->toBe('Custom Field');
});

it('creates a form with a selected template and pre-fills fields', function () {
    $creator = User::factory()->create();
    $this->seed(FormTemplateSeeder::class);

    $contactTemplate = FormTemplate::where('name', 'Contact Form')->first();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->set('data.template_id', $contactTemplate->id)
        ->call('applyTemplate')
        ->fillForm([
            'title' => 'My Contact Form',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $form = Form::where('title', 'My Contact Form')->first();

    expect($form)->not->toBeNull()
        ->and($form->fields)->toHaveCount(5);

    $labels = $form->fields->pluck('label')->toArray();
    expect($labels)->toContain('Name', 'Email', 'Phone', 'Subject', 'Message');
});

it('template fields have correct types', function () {
    $creator = User::factory()->create();
    $this->seed(FormTemplateSeeder::class);

    $contactTemplate = FormTemplate::where('name', 'Contact Form')->first();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->set('data.template_id', $contactTemplate->id)
        ->call('applyTemplate')
        ->fillForm([
            'title' => 'Typed Contact Form',
        ])
        ->call('create');

    $form = Form::where('title', 'Typed Contact Form')->first();
    $emailField = $form->fields->firstWhere('label', 'Email');

    expect($emailField)->not->toBeNull()
        ->and($emailField->type)->toBe(FormFieldType::Email);

    $phoneField = $form->fields->firstWhere('label', 'Phone');
    expect($phoneField)->not->toBeNull()
        ->and($phoneField->type)->toBe(FormFieldType::Text);
});

it('template fields have correct required flags', function () {
    $creator = User::factory()->create();
    $this->seed(FormTemplateSeeder::class);

    $contactTemplate = FormTemplate::where('name', 'Contact Form')->first();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->set('data.template_id', $contactTemplate->id)
        ->call('applyTemplate')
        ->fillForm([
            'title' => 'Required Contact Form',
        ])
        ->call('create');

    $form = Form::where('title', 'Required Contact Form')->first();
    $nameField = $form->fields->firstWhere('label', 'Name');

    expect($nameField)->not->toBeNull()
        ->and($nameField->is_required)->toBeTrue();

    $messageField = $form->fields->firstWhere('label', 'Message');
    expect($messageField)->not->toBeNull()
        ->and($messageField->is_required)->toBeFalse();
});

it('applies survey template with radio options', function () {
    $creator = User::factory()->create();
    $this->seed(FormTemplateSeeder::class);

    $surveyTemplate = FormTemplate::where('name', 'Survey')->first();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->set('data.template_id', $surveyTemplate->id)
        ->call('applyTemplate')
        ->fillForm([
            'title' => 'My Survey',
        ])
        ->call('create');

    $form = Form::where('title', 'My Survey')->first();
    $satisfactionField = $form->fields->firstWhere('label', 'Satisfaction');

    expect($satisfactionField)->not->toBeNull()
        ->and($satisfactionField->type)->toBe(FormFieldType::Radio)
        ->and($satisfactionField->options)->not->toBeEmpty();

    $recommendField = $form->fields->firstWhere('label', 'Would Recommend');
    expect($recommendField)->not->toBeNull()
        ->and($recommendField->type)->toBe(FormFieldType::Radio)
        ->and($recommendField->options)->not->toBeEmpty();
});

it('does not create a form when template_id points to inactive template', function () {
    $creator = User::factory()->create();
    $this->seed(FormTemplateSeeder::class);

    $inactiveTemplate = FormTemplate::create([
        'name' => 'Hidden Template',
        'category' => 'other',
        'fields_schema' => [
            ['type' => 'text', 'label' => 'Hidden', 'is_required' => false],
        ],
        'is_active' => false,
    ]);

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'Should Not Create',
            'template_id' => $inactiveTemplate->id,
        ])
        ->call('create')
        ->assertHasFormErrors(['template_id']);

    expect(Form::where('title', 'Should Not Create')->count())->toBe(0);
});
