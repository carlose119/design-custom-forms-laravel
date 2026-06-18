<?php

namespace App\Policies;

use App\Models\Form;
use App\Models\User;

/**
 * Per-record authorization for Forms (RNF-13 per-creator isolation).
 *
 * Every ability is granted only to the creator who owns the form. The resource
 * query scoping already hides other creators' forms from lists; this policy is
 * the per-record defense-in-depth layer covering direct access, duplicate and
 * any future cross-tenant entry points. Auto-discovered by convention for
 * App\Models\Form.
 */
class FormPolicy
{
    public function view(User $user, Form $form): bool
    {
        return $user->id === $form->user_id;
    }

    public function update(User $user, Form $form): bool
    {
        return $user->id === $form->user_id;
    }

    public function delete(User $user, Form $form): bool
    {
        return $user->id === $form->user_id;
    }

    /**
     * Custom ability: duplicating a form reuses the owner check.
     */
    public function duplicate(User $user, Form $form): bool
    {
        return $user->id === $form->user_id;
    }
}
