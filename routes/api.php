<?php

use App\Http\Controllers\Api\V1\FormController;
use App\Http\Controllers\Api\V1\ResponseController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes (v1)
|--------------------------------------------------------------------------
| All routes here are mounted under the `/api` prefix by Laravel's
| `withRouting(api: …)` call in bootstrap/app.php. The `v1` segment
| freezes the URL contract so future breaking changes can ship under
| `/api/v2` while the v1 surface keeps working.
|
| Every route in this file is protected by the `auth:sanctum` guard
| — a request without a valid personal access token returns 401. The
| per-record `view` ability (FormPolicy) layers on top to enforce
| RNF-13 per-creator isolation: an authenticated user cannot read or
| write another creator's form through the API.
*/

Route::middleware('auth:sanctum')->prefix('v1')->group(function () {
    Route::get('/forms', [FormController::class, 'index'])->name('api.v1.forms.index');
    Route::get('/forms/{form}/responses', [FormController::class, 'responses'])->name('api.v1.forms.responses.index');
    Route::get('/forms/{form}/responses/{response}', [FormController::class, 'showResponse'])->name('api.v1.forms.responses.show');
    Route::post('/forms/{form}/responses', [ResponseController::class, 'store'])->name('api.v1.forms.responses.store');
});
