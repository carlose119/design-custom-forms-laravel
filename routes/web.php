<?php

use App\Http\Controllers\EmbedController;
use App\Http\Controllers\PreviewController;
use App\Http\Controllers\SocialiteController;
use App\Livewire\Public\PublicForm;
use Illuminate\Support\Facades\Route;

// Login redirect — Laravel's `auth` middleware redirects to `route('login')`
// when an unauthenticated user hits a protected route. Filament owns the
// actual login at `filament.admin.auth.login`, so this catch-all simply
// forwards the visitor there.
Route::get('/login', fn () => redirect()->route('filament.admin.auth.login'))
    ->name('login');

// Social login — open to unauthenticated visitors.
Route::get('/auth/{provider}/redirect', [SocialiteController::class, 'redirect'])
    ->name('socialite.redirect');
Route::get('/auth/{provider}/callback', [SocialiteController::class, 'callback'])
    ->name('socialite.callback');

Route::get('/', function () {
    return view('public.home');
});

// Public form route — no auth middleware. The slug is bound to the
// PublicForm Livewire component which 404s on missing slugs and shows
// a "not available" view for non-published forms.
Route::get('/f/{slug}', PublicForm::class)->name('public.form');

// Embed route — renders the form in a minimal layout suitable for iframe
// embedding on external sites. Sets headers to allow framing from any origin.
Route::get('/embed/{slug}', [EmbedController::class, 'show'])->name('embed.form');

// Form preview — authenticated, creator-only. Renders the same public
// form view but in preview mode (no submit, no availability check).
Route::get('/admin/forms/{form}/preview', [PreviewController::class, 'show'])
    ->middleware(['auth', 'verified'])
    ->name('forms.preview');
