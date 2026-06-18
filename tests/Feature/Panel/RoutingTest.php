<?php

it('renders the Filament login screen', function () {
    $this->get('/admin/login')->assertStatus(200);
});

it('renders the public front placeholder', function () {
    $this->get('/')->assertStatus(200);
});
