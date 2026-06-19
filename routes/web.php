<?php

use App\Livewire\Public\PublicForm;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('public.home');
});

// Public form route — no auth middleware. The slug is bound to the
// PublicForm Livewire component which 404s on missing slugs and shows
// a "not available" view for non-published forms.
Route::get('/f/{slug}', PublicForm::class)->name('public.form');
