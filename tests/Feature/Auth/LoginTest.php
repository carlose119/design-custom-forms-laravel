<?php

use App\Models\User;
use Filament\Auth\Pages\Login;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

beforeEach(function () {
    // Reset rate limiters so each test starts with a clean throttle counter.
    Cache::flush();
});

it('authenticates a verified creator with correct credentials', function () {
    $user = User::factory()->create(['email' => 'creator@example.com']);

    Livewire::test(Login::class)
        ->fillForm(['email' => 'creator@example.com', 'password' => 'password'])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($user);
});

it('rejects an incorrect password with a validation error', function () {
    User::factory()->create(['email' => 'creator@example.com']);

    Livewire::test(Login::class)
        ->fillForm(['email' => 'creator@example.com', 'password' => 'wrong-password'])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);
});

it('blocks panel access for an unverified creator pending verification', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)
        ->get('/admin')
        ->assertRedirect(route('filament.admin.auth.email-verification.prompt'));

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('throttles repeated failed login attempts', function () {
    User::factory()->create(['email' => 'creator@example.com']);

    // The first five failures fail with a credentials validation error.
    foreach (range(1, 5) as $attempt) {
        Livewire::test(Login::class)
            ->fillForm(['email' => 'creator@example.com', 'password' => 'wrong-password'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);
    }

    // The sixth attempt is throttled before validation: no credentials error
    // is raised and the visitor remains a guest.
    Livewire::test(Login::class)
        ->fillForm(['email' => 'creator@example.com', 'password' => 'wrong-password'])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    $this->assertGuest();
});
