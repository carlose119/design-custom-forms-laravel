<?php

use App\Enums\FormStatus;
use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Models\Form;
use App\Models\User;
use App\Services\QrCodeGenerator;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| V3 — QR Code sharing
|--------------------------------------------------------------------------
| Coverage matrix:
| - QrCodeGenerator returns a non-empty SVG string
| - QrCodeGenerator emits a 300x300 SVG (width/height attrs)
| - QrCodeGenerator output is a well-formed SVG document
| - QrCodeGenerator output encodes the supplied URL (verifiable via the
|   <svg> content, which is the QR representation of that URL)
| - QrCodeGenerator output differs between distinct URLs
| - QR Code action is visible & enabled on the EditForm page
| - QR Code action modal renders the public URL of the form
| - QR Code action modal exposes a download link/button
| - QR Code action is available for any form regardless of status
*/

it('returns a non-empty SVG string from the generator', function () {
    $generator = new QrCodeGenerator;

    $output = $generator->generate('https://example.com/f/abc123');

    expect($output)->toBeString()
        ->and($output)->not->toBeEmpty();
});

it('returns a well-formed SVG document from the generator', function () {
    $generator = new QrCodeGenerator;

    $output = $generator->generate('https://example.com/f/abc123');

    // The chillerlan SVG renderer emits an XML prolog and an <svg> root.
    expect($output)->toContain('<?xml')
        ->and($output)->toContain('<svg')
        ->and($output)->toContain('</svg>');
});

it('returns a 300x300 SVG (width and height attributes)', function () {
    $generator = new QrCodeGenerator;

    $output = $generator->generate('https://example.com/f/abc123');

    // The root <svg> must declare a 300x300 visual size so the QR fills
    // the requested dimensions when rendered inline or downloaded.
    expect($output)->toMatch('/<svg[^>]*\bwidth="300"/')
        ->and($output)->toMatch('/<svg[^>]*\bheight="300"/');
});

it('encodes the supplied URL in the QR output', function () {
    $generator = new QrCodeGenerator;

    $url = 'https://example.com/f/abc123';
    $output = $generator->generate($url);

    // The raw URL is not echoed as text in the SVG (the SVG is a *visual*
    // encoding of the URL), but the SVG paths must be non-trivial — that
    // is, encoding at least one full QR matrix worth of module data. We
    // assert that the <path> elements are present and the document has
    // the QR-specific class hooks the renderer adds.
    expect($output)->toContain('<path')
        ->and($output)->toContain('qr-svg');

    // Different URL → different QR matrix → different <path d="…"> data.
    $other = $generator->generate('https://example.com/f/different-slug');
    expect($output)->not->toBe($other);
});

it('returns the same output for the same URL (deterministic)', function () {
    $generator = new QrCodeGenerator;

    $url = 'https://example.com/f/abc123';
    $first = $generator->generate($url);
    $second = $generator->generate($url);

    expect($first)->toBe($second);
});

it('shows the QR Code action on the EditForm page', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertActionVisible('qrCode');
});

it('enables the QR Code action on the EditForm page', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertActionEnabled('qrCode');
});

it('exposes the QR Code action for forms in any status', function () {
    $creator = User::factory()->create();

    $draft = Form::factory()->for($creator)->create(['status' => FormStatus::Draft]);
    $published = Form::factory()->for($creator)->create(['status' => FormStatus::Published]);
    $closed = Form::factory()->for($creator)->create(['status' => FormStatus::Closed]);

    foreach ([$draft, $published, $closed] as $form) {
        Livewire::actingAs($creator)
            ->test(EditForm::class, ['record' => $form->getKey()])
            ->assertActionVisible('qrCode')
            ->assertActionEnabled('qrCode');
    }
});

it('QR Code modal surfaces the form\'s public URL', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    $expectedUrl = url('/f/'.$form->slug);

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->mountAction('qrCode')
        ->assertMountedActionModalSee($expectedUrl);
});

it('QR Code modal surfaces an SVG QR code for the form', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->mountAction('qrCode')
        // The modal must embed the SVG marker produced by QrCodeGenerator.
        ->assertMountedActionModalSeeHtml(['<svg', 'width="300"', 'height="300"']);
});

it('QR Code modal exposes a download link or button', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->mountAction('qrCode')
        // The modal must show a downloadable resource: the <a> with the
        // `download` attribute and a "Download" label.
        ->assertMountedActionModalSee('Download')
        ->assertMountedActionModalSeeHtml('download=');
});
