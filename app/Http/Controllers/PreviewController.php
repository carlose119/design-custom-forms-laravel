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

        return view('livewire.public.public-form', [
            'form' => $form,
            'fields' => $form->fields,
            'slug' => $form->slug,
            'preview' => true,
            'submitted' => false,
            'notAvailable' => false,
            'availabilityState' => 'open',
        ]);
    }
}
