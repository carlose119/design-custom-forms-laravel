<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\FormResource;
use App\Http\Resources\ResponseResource;
use App\Models\Form;
use App\Models\Response;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response as HttpResponse;

/**
 * v1 API endpoints for browsing a creator's forms and their responses.
 *
 * All routes in this controller are protected by `auth:sanctum` (the
 * token guard installed by Laravel Sanctum) AND by the per-record
 * FormPolicy `view` ability. The token gives the user a session
 * (proves who they are); the policy authorizes the per-record access
 * (RNF-13 per-creator isolation, defense-in-depth).
 */
class FormController extends Controller
{
    use AuthorizesRequests;

    /**
     * GET /api/v1/forms
     *
     * List every form owned by the authenticated creator. Other
     * creators' forms are NOT included — list-level isolation is
     * enforced by scoping the query to the authenticated user.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $forms = Form::query()
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->get();

        return FormResource::collection($forms);
    }

    /**
     * GET /api/v1/forms/{form}/responses
     *
     * Paginated list of the responses submitted to the given form.
     * Capped at 50 per page (the API spec). The per-record `view`
     * ability gates access: a non-owner gets a 403, not a 200 with
     * an empty list.
     */
    public function responses(Request $request, Form $form): AnonymousResourceCollection
    {
        $this->authorize('view', $form);

        $responses = $form->responses()
            ->latest('submitted_at')
            ->latest('id')
            ->paginate(50);

        return ResponseResource::collection($responses);
    }

    /**
     * GET /api/v1/forms/{form}/responses/{response}
     *
     * Single response with every field value rendered. The route
     * binding uses the standard `Response` model so Laravel 404s when
     * the response does not exist OR when it does not belong to the
     * given form. Cross-creator access is denied at the policy layer.
     */
    public function showResponse(Request $request, Form $form, Response $response): ResponseResource
    {
        $this->authorize('view', $form);

        // Defence-in-depth: the implicit binding on {response} matches
        // by id regardless of which form the response belongs to, so
        // we still need to verify the response is the form's. This
        // shields against a 200 on a leaked id when the response id
        // is for some other form the caller can also view.
        abort_unless(
            (int) $response->form_id === (int) $form->id,
            HttpResponse::HTTP_NOT_FOUND,
        );

        return new ResponseResource($response);
    }
}
