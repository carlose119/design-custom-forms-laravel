<?php

use App\Models\User;

it('shows the My Forms empty state to a verified creator', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/admin')
        ->assertStatus(200)
        ->assertSee('You have no forms yet');
});

it('redirects unauthenticated visitors to the login page', function () {
    $this->get('/admin')->assertRedirect(route('filament.admin.auth.login'));
});

it('ends the session on logout', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/admin/logout');

    $this->assertGuest();

    $this->get('/admin')->assertRedirect(route('filament.admin.auth.login'));
});
