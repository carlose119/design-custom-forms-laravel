<?php

use App\Models\User;
use Filament\Auth\Notifications\VerifyEmail;
use Filament\Auth\Pages\Register;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    // Reset rate limiters so each test starts with a clean throttle counter.
    Cache::flush();
});

it('registers a new creator account', function () {
    Notification::fake();

    Livewire::test(Register::class)
        ->fillForm([
            'name' => 'Jane Creator',
            'email' => 'jane@example.com',
            'password' => 'super-secret',
            'passwordConfirmation' => 'super-secret',
        ])
        ->call('register')
        ->assertHasNoFormErrors();

    $user = User::where('email', 'jane@example.com')->first();

    expect($user)->not->toBeNull()
        ->and($user->name)->toBe('Jane Creator');
});

it('dispatches a signed verification email on registration', function () {
    Notification::fake();

    Livewire::test(Register::class)
        ->fillForm([
            'name' => 'Jane Creator',
            'email' => 'verify@example.com',
            'password' => 'super-secret',
            'passwordConfirmation' => 'super-secret',
        ])
        ->call('register')
        ->assertHasNoFormErrors();

    $user = User::where('email', 'verify@example.com')->first();

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('rejects a duplicate email with a validation error', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    Livewire::test(Register::class)
        ->fillForm([
            'name' => 'Jane Creator',
            'email' => 'taken@example.com',
            'password' => 'super-secret',
            'passwordConfirmation' => 'super-secret',
        ])
        ->call('register')
        ->assertHasFormErrors(['email']);
});

it('rejects a weak password with a validation error', function () {
    Livewire::test(Register::class)
        ->fillForm([
            'name' => 'Jane Creator',
            'email' => 'weak@example.com',
            'password' => 'short',
            'passwordConfirmation' => 'short',
        ])
        ->call('register')
        ->assertHasFormErrors(['password']);
});

it('rejects missing required fields with validation errors', function () {
    Livewire::test(Register::class)
        ->fillForm([
            'email' => 'missing@example.com',
            'password' => 'super-secret',
            'passwordConfirmation' => 'super-secret',
        ])
        ->call('register')
        ->assertHasFormErrors(['name']);
});
