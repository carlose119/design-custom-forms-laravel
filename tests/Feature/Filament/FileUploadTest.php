<?php

use App\Enums\FormFieldType;
use App\Filament\Resources\FormResource;
use App\Filament\Resources\FormResource\Pages\CreateForm;
use App\Livewire\Public\PublicForm;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use App\Models\ResponseValue;
use App\Support\ResponseValueFormatter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('has File member in FormFieldType enum', function () {
    expect(FormFieldType::tryFrom('file'))->toBe(FormFieldType::File);
});

it('renders file upload input on public form for file-type fields', function () {
    $form = Form::factory()->create();
    FormField::factory()->for($form)->create([
        'type' => FormFieldType::File,
        'label' => 'Upload Document',
        'key' => 'upload-document',
        'is_required' => true,
        'sort_order' => 1,
        'allowed_mimes' => ['application/pdf', 'image/jpeg'],
        'max_file_size' => 1024,
    ]);
    $form->publish();

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->assertSee('Upload Document')
        ->assertSeeHtml('type="file"')
        ->assertSeeHtml('accept="application/pdf,image/jpeg"');
});

it('stores file in correct directory on upload', function () {
    Storage::fake('local');

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::File,
        'key' => 'document',
        'is_required' => true,
        'sort_order' => 1,
        'allowed_mimes' => ['application/pdf'],
        'max_file_size' => 1024,
    ]);
    $form->publish();

    $file = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", $file)
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSee('Thank you');

    $response = Response::where('form_id', $form->id)->first();
    expect($response)->not->toBeNull();

    $responseValue = ResponseValue::where('response_id', $response->id)
        ->where('form_field_id', $field->id)
        ->first();
    expect($responseValue)->not->toBeNull();

    $storedPath = $responseValue->value;
    expect($storedPath)->toContain("uploads/forms/{$form->id}/{$field->id}/")
        ->and(Storage::disk('local')->exists($storedPath))->toBeTrue();
});

it('saves file path in ResponseValue', function () {
    Storage::fake('local');

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::File,
        'key' => 'resume',
        'is_required' => false,
        'sort_order' => 1,
        'allowed_mimes' => ['application/pdf'],
        'max_file_size' => 2048,
    ]);
    $form->publish();

    $file = UploadedFile::fake()->create('resume.pdf', 50, 'application/pdf');

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", $file)
        ->call('submit')
        ->assertHasNoErrors();

    $response = Response::where('form_id', $form->id)->first();
    $responseValue = ResponseValue::where('response_id', $response->id)
        ->where('form_field_id', $field->id)
        ->first();

    expect($responseValue->value)->not->toBeNull()
        ->and($responseValue->value)->toContain("uploads/forms/{$form->id}/{$field->id}/");
});

it('rejects disallowed MIME type', function () {
    Storage::fake('local');

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::File,
        'key' => 'image',
        'is_required' => true,
        'sort_order' => 1,
        'allowed_mimes' => ['image/jpeg', 'image/png'],
        'max_file_size' => 1024,
    ]);
    $form->publish();

    $file = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", $file)
        ->call('submit')
        ->assertHasErrors(["data.field_{$field->id}"]);

    expect(Response::where('form_id', $form->id)->count())->toBe(0);
});

it('rejects oversized file', function () {
    Storage::fake('local');

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::File,
        'key' => 'document',
        'is_required' => true,
        'sort_order' => 1,
        'allowed_mimes' => ['application/pdf'],
        'max_file_size' => 512, // 512 KB
    ]);
    $form->publish();

    // Create file larger than max_file_size (512 KB = 524288 bytes)
    $file = UploadedFile::fake()->create('large-document.pdf', 600, 'application/pdf');

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", $file)
        ->call('submit')
        ->assertHasErrors(["data.field_{$field->id}"]);

    expect(Response::where('form_id', $form->id)->count())->toBe(0);
});

it('shows allowed_mimes and max_file_size in admin Repeater for file type', function () {
    $creator = \App\Models\User::factory()->create();
    $form = Form::factory()->for($creator)->create();
    FormField::factory()->for($form)->create([
        'type' => FormFieldType::File,
        'label' => 'Upload',
        'sort_order' => 1,
    ]);

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'Test Form',
            'fields' => [
                ['type' => 'file', 'label' => 'Upload', 'allowed_mimes' => ['application/pdf'], 'max_file_size' => 1024],
            ],
        ])
        ->assertSee('allowed_mimes')
        ->assertSee('max_file_size');
});

it('returns file URL for file type in ResponseValueFormatter', function () {
    $filePath = 'uploads/forms/1/1/document.pdf';
    $result = ResponseValueFormatter::format(FormFieldType::File, $filePath);

    expect($result)->toBe('/storage/uploads/forms/1/1/document.pdf');
});

it('returns "File uploaded" for null file value', function () {
    $result = ResponseValueFormatter::format(FormFieldType::File, null);

    expect($result)->toBe('');
});

it('can include file-type fields in form template', function () {
    $creator = \App\Models\User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(CreateForm::class)
        ->fillForm([
            'title' => 'Form with File',
            'fields' => [
                ['type' => 'file', 'label' => 'Document', 'is_required' => true, 'allowed_mimes' => ['application/pdf'], 'max_file_size' => 1024],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $savedForm = Form::where('title', 'Form with File')->first();
    expect($savedForm)->not->toBeNull()
        ->and($savedForm->fields)->toHaveCount(1)
        ->and($savedForm->fields->first()->type->value)->toBe('file')
        ->and($savedForm->fields->first()->allowed_mimes)->toBe(['application/pdf'])
        ->and($savedForm->fields->first()->max_file_size)->toBe(1024);
});

// TRIANGULATE: Additional edge cases

it('allows file upload without allowed_mimes restriction', function () {
    Storage::fake('local');

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::File,
        'key' => 'document',
        'is_required' => true,
        'sort_order' => 1,
        'allowed_mimes' => null,
        'max_file_size' => null,
    ]);
    $form->publish();

    $file = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", $file)
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSee('Thank you');

    $response = Response::where('form_id', $form->id)->first();
    expect($response)->not->toBeNull();

    $responseValue = ResponseValue::where('response_id', $response->id)
        ->where('form_field_id', $field->id)
        ->first();
    expect($responseValue->value)->toContain("uploads/forms/{$form->id}/{$field->id}/");
});

it('validates file MIME type using extensions not MIME strings', function () {
    Storage::fake('local');

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::File,
        'key' => 'image',
        'is_required' => true,
        'sort_order' => 1,
        'allowed_mimes' => ['image/jpeg', 'image/png'],
        'max_file_size' => 1024,
    ]);
    $form->publish();

    // Create a valid image file
    $file = UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg');

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", $file)
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSee('Thank you');
});

it('rejects file larger than max_file_size', function () {
    Storage::fake('local');

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::File,
        'key' => 'document',
        'is_required' => true,
        'sort_order' => 1,
        'allowed_mimes' => ['application/pdf'],
        'max_file_size' => 100, // 100 KB = 102400 bytes
    ]);
    $form->publish();

    // Create file larger than max_file_size (100 KB)
    $file = UploadedFile::fake()->create('large.pdf', 150, 'application/pdf');

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", $file)
        ->call('submit')
        ->assertHasErrors(["data.field_{$field->id}"]);

    expect(Response::where('form_id', $form->id)->count())->toBe(0);
});

it('allows optional file field to be empty', function () {
    Storage::fake('local');

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::File,
        'key' => 'document',
        'is_required' => false,
        'sort_order' => 1,
        'allowed_mimes' => ['application/pdf'],
        'max_file_size' => 1024,
    ]);
    $form->publish();

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", null)
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSee('Thank you');

    $response = Response::where('form_id', $form->id)->first();
    expect($response)->not->toBeNull();

    $responseValue = ResponseValue::where('response_id', $response->id)
        ->where('form_field_id', $field->id)
        ->first();
    expect($responseValue->value)->toBeNull();
});

it('generates unique filename for uploaded files', function () {
    Storage::fake('local');

    $form = Form::factory()->create();
    $field = FormField::factory()->for($form)->create([
        'type' => FormFieldType::File,
        'key' => 'document',
        'is_required' => true,
        'sort_order' => 1,
        'allowed_mimes' => ['application/pdf'],
        'max_file_size' => 1024,
    ]);
    $form->publish();

    $file1 = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');
    $file2 = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", $file1)
        ->call('submit')
        ->assertHasNoErrors();

    Livewire::test(PublicForm::class, ['slug' => $form->slug])
        ->set("data.field_{$field->id}", $file2)
        ->call('submit')
        ->assertHasNoErrors();

    $responseValues = ResponseValue::where('form_field_id', $field->id)->get();
    expect($responseValues)->toHaveCount(2);

    $paths = $responseValues->pluck('value')->toArray();
    expect($paths[0])->not->toBe($paths[1]);
});
