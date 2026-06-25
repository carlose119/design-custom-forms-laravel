<?php

namespace App\Providers;

use App\Livewire\Public\EmbedForm;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Register the embed Livewire component under its short alias so the
        // embed-show view can resolve `<livewire:embed-form>` without relying
        // on the default App\Livewire namespace (EmbedForm lives in the
        // App\Livewire\Public sub-namespace).
        Livewire::component('embed-form', EmbedForm::class);
    }
}
