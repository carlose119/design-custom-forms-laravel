<?php

use App\Models\Form;
use App\Models\User;

it('shows the Form Resource empty state to a verified creator with no forms (Empty state shown when creator has no forms)', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/admin')
        ->assertStatus(200)
        ->assertDontSee('You have no forms yet')
        ->assertSee('No forms yet');
});

it('shows the Form Resource list to a verified creator with forms (Verified creator sees the Form Resource list)', function () {
    $user = User::factory()->create();
    $form = Form::factory()->for($user)->create(['title' => 'My Big Survey']);

    $this->actingAs($user)
        ->get('/admin')
        ->assertStatus(200)
        ->assertSee($form->title);
});

it('redirects unauthenticated visitors to the login page (Unauthenticated dashboard access redirected)', function () {
    $this->get('/admin')->assertRedirect(route('filament.admin.auth.login'));
});

it('ends the session on logout', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/admin/logout');

    $this->assertGuest();

    $this->get('/admin')->assertRedirect(route('filament.admin.auth.login'));
});
