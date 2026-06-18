<?php

use App\Models\User;
use Filament\Auth\Notifications\VerifyEmail;
use Filament\Auth\Pages\EmailVerification\EmailVerificationPrompt;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

beforeEach(function () {
    // Reset rate limiters so the resend test is not throttled by earlier runs.
    Cache::flush();
});

it('redirects an unverified creator to the verification notice when accessing the panel', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get('/admin')
        ->assertRedirect(route('filament.admin.auth.email-verification.prompt'));
});

it('renders the email verification notice for an unverified creator', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get(route('filament.admin.auth.email-verification.prompt'))
        ->assertStatus(200);
});

it('marks the email as verified when the signed verify link is visited', function () {
    $user = User::factory()->unverified()->create();

    $url = URL::temporarySignedRoute(
        'filament.admin.auth.email-verification.verify',
        now()->addMinutes(60),
        [
            'id' => $user->getKey(),
            'hash' => sha1($user->getEmailForVerification()),
        ],
    );

    $this->actingAs($user)
        ->get($url)
        ->assertRedirect();

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('resends a fresh verification email when requested', function () {
    Notification::fake();

    $user = User::factory()->unverified()->create();

    $this->actingAs($user);

    Livewire::test(EmailVerificationPrompt::class)
        ->callAction('resendNotification');

    Notification::assertSentTo($user, VerifyEmail::class);
});
