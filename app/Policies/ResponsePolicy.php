<?php

namespace App\Policies;

use App\Models\Response;
use App\Models\User;

/**
 * Per-record authorization for Responses.
 *
 * The `delete` ability is granted only to the creator who owns the form the
 * response was submitted to. This mirrors FormPolicy and keeps the
 * authorization rule unit-testable and reusable across the Filament panel,
 * future controllers, jobs, or commands. Auto-discovered by Laravel for
 * App\Models\Response.
 */
class ResponsePolicy
{
    public function delete(User $user, Response $response): bool
    {
        return $user->id === $response->form->user_id;
    }
}
