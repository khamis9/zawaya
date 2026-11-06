<?php

namespace App\Http\Requests\Admin;

use App\Models\User;

/**
 * Same fields as creating a user, except the password (reset separately).
 */
class UpdateUserRequest extends StoreUserRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function passwordRules(): array
    {
        return [];
    }

    protected function targetUserId(): ?int
    {
        $user = $this->route('user');

        return $user instanceof User ? $user->id : null;
    }
}
