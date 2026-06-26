<?php

namespace App\Http\Controllers;

use App\Models\Form;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PreviewController extends Controller
{
    public function show(Request $request, Form $form): View
    {
        abort_unless($form->user_id === $request->user()->id, 403);

        // V4 — Multi-language: provide available locales and default locale for the blade template
        $availableLocales = ['es' => 'ES'];
        $localeNames = ['en' => 'EN', 'pt' => 'PT'];
        $translationLocales = $form->translations()->pluck('locale')->toArray();
        foreach ($translationLocales as $loc) {
            $availableLocales[$loc] = $localeNames[$loc] ?? strtoupper($loc);
        }

        return view('livewire.public.public-form', [
            'form' => $form,
            'fields' => $form->fields,
            'slug' => $form->slug,
            'preview' => true,
            'submitted' => false,
            'hasSubmitted' => false,
            'notAvailable' => false,
            'availabilityState' => 'open',
            'availableLocales' => $availableLocales,
            'locale' => 'es',
            'translatedTitle' => $form->title,
            'translatedDescription' => $form->description,
            'brandLogoUrl' => $form->brand_logo_url,
        ]);
    }
}
