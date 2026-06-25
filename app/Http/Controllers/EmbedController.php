<?php

namespace App\Http\Controllers;

use App\Enums\FormStatus;
use App\Models\Form;
use Illuminate\Http\Request;
use Livewire\Livewire;

class EmbedController extends Controller
{
    /**
     * Render a published form in a minimal embed-optimized layout suitable
     * for iframe embedding on external sites. Returns 404 for non-existent
     * or non-published forms.
     *
     * Sets headers to allow iframe embedding from any origin:
     * - X-Frame-Options: not set (or ALLOWALL) to permit framing
     * - Content-Security-Policy: frame-ancestors * to allow any origin
     */
    public function show(Request $request, string $slug)
    {
        $form = Form::where('slug', $slug)->first();

        if ($form === null || $form->status !== FormStatus::Published) {
            abort(404);
        }

        $response = response()->view('livewire.embed-show', [
            'slug' => $slug,
        ]);

        // Allow iframe embedding from any origin
        $response->headers->set('X-Frame-Options', 'ALLOWALL');
        $response->headers->set('Content-Security-Policy', "frame-ancestors *");

        return $response;
    }
}
