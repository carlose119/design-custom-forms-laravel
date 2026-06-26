<?php

use App\Filament\Resources\FormResource\Pages\EditForm;
use App\Mail\FormShareMail;
use App\Models\Form;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| V4 — Form Sharing via Email
|--------------------------------------------------------------------------
| Coverage matrix:
| - FormShareMail renders correct subject
| - FormShareMail includes form title and URL
| - FormShareMail includes creator's message
| - FormShareMail includes form description
| - Share action renders on EditForm page
| - Share action sends email to single recipient
| - Share action sends email to multiple recipients
| - Share action respects rate limiting (10 per minute)
| - Share action validates email format
| - Share action rejects empty recipient list
*/

beforeEach(function () {
    RateLimiter::clear('form-share:' . auth()->id());
    Mail::fake();
});

afterEach(function () {
    Mail::fake(false);
});

it('renders correct subject in FormShareMail', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create(['title' => 'Customer Survey']);

    $mail = new FormShareMail($form, 'recipient@example.com', null);

    expect($mail->envelope()->subject)->toBe('Form Invitation: Customer Survey');
});

it('includes form title and URL in FormShareMail', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create(['title' => 'Feedback Form']);

    $mail = new FormShareMail($form, 'recipient@example.com', null);
    $rendered = $mail->render();

    expect($rendered)->toContain('Feedback Form')
        ->and($rendered)->toContain(url('/f/' . $form->slug));
});

it('includes creator message in FormShareMail when provided', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    $mail = new FormShareMail($form, 'recipient@example.com', 'Please fill this out by Friday.');
    $rendered = $mail->render();

    expect($rendered)->toContain('Please fill this out by Friday.');
});

it('does not include creator message section when message is null', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    $mail = new FormShareMail($form, 'recipient@example.com', null);
    $rendered = $mail->render();

    // The message section should not be rendered
    expect($rendered)->not->toContain('Personal Message');
});

it('includes form description in FormShareMail when provided', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create([
        'description' => 'We value your feedback on our services.',
    ]);

    $mail = new FormShareMail($form, 'recipient@example.com', null);
    $rendered = $mail->render();

    expect($rendered)->toContain('We value your feedback on our services.');
});

it('shows share action on EditForm page', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertActionVisible('shareViaEmail');
});

it('share action is enabled on EditForm page', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->assertActionEnabled('shareViaEmail');
});

it('share action sends email to single recipient', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create(['title' => 'My Form']);

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->callAction('shareViaEmail', [
            'emails' => 'alice@example.com',
            'message' => null,
        ]);

    Mail::assertSent(FormShareMail::class, function (FormShareMail $mail) {
        return $mail->hasTo('alice@example.com')
            && $mail->hasSubject('Form Invitation: My Form');
    });
});

it('share action sends email to multiple recipients', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create(['title' => 'Survey']);

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->callAction('shareViaEmail', [
            'emails' => 'alice@example.com, bob@example.com, carol@example.com',
            'message' => 'Please respond!',
        ]);

    Mail::assertSent(FormShareMail::class, 3);

    Mail::assertSent(FormShareMail::class, function (FormShareMail $mail) {
        return $mail->hasTo('alice@example.com');
    });
    Mail::assertSent(FormShareMail::class, function (FormShareMail $mail) {
        return $mail->hasTo('bob@example.com');
    });
    Mail::assertSent(FormShareMail::class, function (FormShareMail $mail) {
        return $mail->hasTo('carol@example.com');
    });
});

it('share action respects rate limiting at 10 per minute', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    // Exhaust the rate limiter: 10 emails per minute
    for ($i = 0; $i < 10; $i++) {
        Livewire::actingAs($creator)
            ->test(EditForm::class, ['record' => $form->getKey()])
            ->callAction('shareViaEmail', [
                'emails' => "user{$i}@example.com",
                'message' => null,
            ]);
    }

    // Exactly 10 emails should have been sent
    Mail::assertSent(FormShareMail::class, 10);

    // The 11th attempt should be rate-limited — still only 10 total
    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->callAction('shareViaEmail', [
            'emails' => 'overflow@example.com',
            'message' => null,
        ]);

    // Still exactly 10 — the 11th was blocked
    Mail::assertSent(FormShareMail::class, 10);
});

it('share action validates email format', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->callAction('shareViaEmail', [
            'emails' => 'not-an-email',
            'message' => null,
        ]);

    // Invalid email should not result in any mail being sent
    Mail::assertNothingSent();
});

it('share action rejects empty recipient list', function () {
    $creator = User::factory()->create();
    $form = Form::factory()->for($creator)->create();

    Livewire::actingAs($creator)
        ->test(EditForm::class, ['record' => $form->getKey()])
        ->callAction('shareViaEmail', [
            'emails' => '',
            'message' => null,
        ]);

    // Empty recipient list should not result in any mail being sent
    Mail::assertNothingSent();
});
