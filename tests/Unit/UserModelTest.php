<?php

use App\Models\User;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Hash;

it('implements the MustVerifyEmail contract', function () {
    $user = User::factory()->create();

    expect($user)->toBeInstanceOf(MustVerifyEmail::class);
});

it('hashes the password on save and never stores plaintext', function () {
    $user = User::factory()->create(['password' => 'secret-password']);

    expect($user->password)
        ->not->toBe('secret-password')
        ->and(Hash::check('secret-password', $user->password))->toBeTrue();
});
