<?php

use App\Enums\FormStatus;
use App\Filament\Resources\FormResource;
use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Models\Form;
use App\Models\FormField;
use App\Models\User;
use Livewire\Livewire;

it('returns 200 for published form (Embed route renders published form)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Published,
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    $response = $this->get("/embed/{$form->slug}");

    $response->assertOk();
});

it('returns 404 for draft form (Embed route rejects draft form)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Draft,
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    $response = $this->get("/embed/{$form->slug}");

    $response->assertStatus(404);
});

it('returns 404 for non-existent slug (Embed route 404s on missing slug)', function () {
    $response = $this->get('/embed/non-existent-slug');

    $response->assertStatus(404);
});

it('does not show navigation or footer (Embed has no page chrome)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Published,
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    $response = $this->get("/embed/{$form->slug}");

    $response->assertOk();
    // Embed layout should not contain navigation elements
    $response->assertDontSee('<nav');
    $response->assertDontSee('<footer');
    $response->assertDontSee('FormFlow');
});

it('renders form fields correctly (Embed renders all field types)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Published,
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Full Name', 'sort_order' => 1]);
    FormField::factory()->for($form)->create(['type' => 'email', 'label' => 'Email Address', 'sort_order' => 2]);
    FormField::factory()->for($form)->create(['type' => 'textarea', 'label' => 'Comments', 'sort_order' => 3]);

    $response = $this->get("/embed/{$form->slug}");

    $response->assertOk()
        ->assertSee('Full Name')
        ->assertSee('Email Address')
        ->assertSee('Comments');
});

it('applies brand colors (Embed applies brand primary and background colors)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Published,
        'brand_primary_color' => '#EF4444',
        'brand_background_color' => '#1F2937',
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    $response = $this->get("/embed/{$form->slug}");

    $response->assertOk()
        ->assertSee('#EF4444')
        ->assertSee('#1F2937')
        ->assertSee('--form-primary-color')
        ->assertSee('--form-bg-color');
});

it('uses default colors when brand settings are null (Embed default color fallback)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Published,
        'brand_primary_color' => null,
        'brand_background_color' => null,
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    $response = $this->get("/embed/{$form->slug}");

    $response->assertOk()
        ->assertSee('--form-primary-color: #3B82F6')
        ->assertSee('--form-bg-color: #FFFFFF');
});

it('sets X-Frame-Options header for iframe embedding (Embed allows framing)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Published,
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    $response = $this->get("/embed/{$form->slug}");

    $response->assertOk();
    // The embed route should NOT set X-Frame-Options: DENY
    // It should either omit it or set it to ALLOWALL
    $headers = $response->headers;
    $xFrameOptions = $headers->get('X-Frame-Options');
    // Should not be DENY or SAMEORIGIN
    expect($xFrameOptions === 'DENY' || $xFrameOptions === 'SAMEORIGIN')->toBeFalse();
});

it('sets CSP header to allow framing (Embed CSP allows any origin framing)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Published,
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    $response = $this->get("/embed/{$form->slug}");

    $response->assertOk();
    // Should not have a CSP frame-ancestors directive blocking framing
    $headers = $response->headers;
    $csp = $headers->get('Content-Security-Policy');
    // If CSP is set, it should not block framing with frame-ancestors 'none'
    if ($csp) {
        expect($csp)->not->toContain("frame-ancestors 'none'");
    }
});

it('shows embed action on EditForm page (Embed action visible on edit page)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertActionVisible('embed');
});

it('embed action is enabled for all forms (Embed action always available)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertActionEnabled('embed');
});

it('shows logo on embed form when brand_logo_url is set (Embed shows brand logo)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Published,
        'brand_logo_url' => 'https://example.com/logo.png',
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    $response = $this->get("/embed/{$form->slug}");

    $response->assertOk()
        ->assertSee('https://example.com/logo.png')
        ->assertSee('brand-logo');
});

it('does not show logo when brand_logo_url is null (Embed no logo when null)', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'status' => FormStatus::Published,
        'brand_logo_url' => null,
    ]);
    FormField::factory()->for($form)->create(['type' => 'text', 'label' => 'Name', 'sort_order' => 1]);

    $response = $this->get("/embed/{$form->slug}");

    $response->assertOk()
        ->assertDontSee('brand-logo');
});
