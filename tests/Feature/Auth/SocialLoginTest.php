<?php

use App\Models\User;
use App\Models\SocialiteProvider;
use Illuminate\Support\Facades\Route;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

it('defines social login redirect route', function () {
    $this->get('/auth/google/redirect')
        ->assertStatus(302); // Redirect to OAuth — confirms route exists
});

it('defines social login callback route', function () {
    // The callback route exists but will error without valid OAuth state —
    // that proves the route resolves to the controller.
    $this->get('/auth/google/callback')
        ->assertStatus(500); // Socialite throws InvalidStateException — route exists
});

it('unauthenticated user can access social login redirect', function () {
    $mock = \Mockery::mock();
    $mock->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.com/o/oauth2/auth'));
    Socialite::shouldReceive('driver')->with('google')->andReturn($mock);

    $this->get('/auth/google/redirect')->assertRedirect();
});

it('redirects to Google OAuth provider', function () {
    $mock = \Mockery::mock();
    $mock->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.com/o/oauth2/auth'));
    Socialite::shouldReceive('driver')->with('google')->andReturn($mock);

    $this->get('/auth/google/redirect')
        ->assertRedirect('https://accounts.google.com/o/oauth2/auth');
});

it('redirects to Microsoft OAuth provider', function () {
    $mock = \Mockery::mock();
    $mock->shouldReceive('redirect')->once()->andReturn(redirect('https://login.microsoftonline.com/common/oauth2/v2.0/authorize'));
    Socialite::shouldReceive('driver')->with('microsoft')->andReturn($mock);

    $this->get('/auth/microsoft/redirect')
        ->assertRedirect('https://login.microsoftonline.com/common/oauth2/v2.0/authorize');
});

it('creates a new user on Google callback', function () {
    $socialiteUser = \Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getId')->andReturn('google-123');
    $socialiteUser->shouldReceive('getName')->andReturn('Google User');
    $socialiteUser->shouldReceive('getEmail')->andReturn('google-user@example.com');
    $socialiteUser->shouldReceive('getAvatar')->andReturn('https://example.com/avatar.jpg');
    $socialiteUser->shouldReceive('getToken')->andReturn('google-access-token');
    $socialiteUser->shouldReceive('getRefreshToken')->andReturn(null);
    $socialiteUser->shouldReceive('getExpiresIn')->andReturn(null);
    $socialiteUser->shouldReceive('getTokenResponseBody')->andReturn([]);

    $mockDriver = \Mockery::mock();
    $mockDriver->shouldReceive('user')->andReturn($socialiteUser);
    Socialite::shouldReceive('driver')->with('google')->andReturn($mockDriver);

    $this->get('/auth/google/callback');

    $this->assertDatabaseHas('users', [
        'email' => 'google-user@example.com',
        'name' => 'Google User',
    ]);

    $this->assertDatabaseHas('socialite_providers', [
        'provider' => 'google',
        'provider_id' => 'google-123',
    ]);

    $this->assertAuthenticated();
});

it('creates a new user on Microsoft callback', function () {
    $socialiteUser = \Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getId')->andReturn('ms-456');
    $socialiteUser->shouldReceive('getName')->andReturn('Microsoft User');
    $socialiteUser->shouldReceive('getEmail')->andReturn('ms-user@example.com');
    $socialiteUser->shouldReceive('getAvatar')->andReturn('https://example.com/avatar.jpg');
    $socialiteUser->shouldReceive('getToken')->andReturn('ms-access-token');
    $socialiteUser->shouldReceive('getRefreshToken')->andReturn(null);
    $socialiteUser->shouldReceive('getExpiresIn')->andReturn(null);
    $socialiteUser->shouldReceive('getTokenResponseBody')->andReturn([]);

    $mockDriver = \Mockery::mock();
    $mockDriver->shouldReceive('user')->andReturn($socialiteUser);
    Socialite::shouldReceive('driver')->with('microsoft')->andReturn($mockDriver);

    $this->get('/auth/microsoft/callback');

    $this->assertDatabaseHas('users', [
        'email' => 'ms-user@example.com',
        'name' => 'Microsoft User',
    ]);

    $this->assertDatabaseHas('socialite_providers', [
        'provider' => 'microsoft',
        'provider_id' => 'ms-456',
    ]);

    $this->assertAuthenticated();
});

it('finds existing user on Google callback when email matches', function () {
    $existingUser = User::factory()->create(['email' => 'existing@example.com']);

    $socialiteUser = \Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getId')->andReturn('google-789');
    $socialiteUser->shouldReceive('getName')->andReturn('Google User');
    $socialiteUser->shouldReceive('getEmail')->andReturn('existing@example.com');
    $socialiteUser->shouldReceive('getAvatar')->andReturn('https://example.com/avatar.jpg');
    $socialiteUser->shouldReceive('getToken')->andReturn('google-token');
    $socialiteUser->shouldReceive('getRefreshToken')->andReturn(null);
    $socialiteUser->shouldReceive('getExpiresIn')->andReturn(null);
    $socialiteUser->shouldReceive('getTokenResponseBody')->andReturn([]);

    $mockDriver = \Mockery::mock();
    $mockDriver->shouldReceive('user')->andReturn($socialiteUser);
    Socialite::shouldReceive('driver')->with('google')->andReturn($mockDriver);

    $this->get('/auth/google/callback');

    $this->assertDatabaseHas('socialite_providers', [
        'user_id' => $existingUser->id,
        'provider' => 'google',
        'provider_id' => 'google-789',
    ]);

    // Should NOT create a duplicate user
    $this->assertDatabaseCount('users', 1);
    $this->assertAuthenticatedAs($existingUser);
});

it('updates provider token on Google callback when provider exists', function () {
    $user = User::factory()->create();

    SocialiteProvider::create([
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-existing',
        'provider_token' => 'old-token',
    ]);

    $socialiteUser = \Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getId')->andReturn('google-existing');
    $socialiteUser->shouldReceive('getName')->andReturn($user->name);
    $socialiteUser->shouldReceive('getEmail')->andReturn($user->email);
    $socialiteUser->shouldReceive('getAvatar')->andReturn('https://example.com/avatar.jpg');
    $socialiteUser->shouldReceive('getToken')->andReturn('new-token');
    $socialiteUser->shouldReceive('getRefreshToken')->andReturn('new-refresh-token');
    $socialiteUser->shouldReceive('getExpiresIn')->andReturn(null);
    $socialiteUser->shouldReceive('getTokenResponseBody')->andReturn([]);

    $mockDriver = \Mockery::mock();
    $mockDriver->shouldReceive('user')->andReturn($socialiteUser);
    Socialite::shouldReceive('driver')->with('google')->andReturn($mockDriver);

    $this->get('/auth/google/callback');

    $this->assertDatabaseHas('socialite_providers', [
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_id' => 'google-existing',
        'provider_token' => 'new-token',
        'provider_refresh_token' => 'new-refresh-token',
    ]);

    $this->assertAuthenticatedAs($user);
});

it('redirects to admin panel after successful callback', function () {
    $socialiteUser = \Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getId')->andReturn('google-999');
    $socialiteUser->shouldReceive('getName')->andReturn('Google User');
    $socialiteUser->shouldReceive('getEmail')->andReturn('redirect-test@example.com');
    $socialiteUser->shouldReceive('getAvatar')->andReturn('https://example.com/avatar.jpg');
    $socialiteUser->shouldReceive('getToken')->andReturn('token');
    $socialiteUser->shouldReceive('getRefreshToken')->andReturn(null);
    $socialiteUser->shouldReceive('getExpiresIn')->andReturn(null);
    $socialiteUser->shouldReceive('getTokenResponseBody')->andReturn([]);

    $mockDriver = \Mockery::mock();
    $mockDriver->shouldReceive('user')->andReturn($socialiteUser);
    Socialite::shouldReceive('driver')->with('google')->andReturn($mockDriver);

    $this->get('/auth/google/callback')
        ->assertRedirect(route('filament.admin.pages.dashboard'));
});
