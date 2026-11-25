<?php

namespace App\Http\Resources;

use App\Actions\Users\GuardAdministrators;
use App\Models\User;
use App\Support\Impersonation;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => Phone::present($this->phone),
            'role' => $this->primaryRole()?->value,
            'locale' => $this->locale->value,
            'is_active' => $this->is_active,
            'two_factor_enabled' => $this->two_factor_confirmed_at !== null,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
            // Null on accounts whose password was set before this was recorded.
            'password_changed_at' => $this->password_changed_at?->toIso8601String(),
            'password_changed_by' => $this->passwordChangedBy === null ? null : [
                'id' => $this->passwordChangedBy->id,
                'name' => $this->passwordChangedBy->name,
            ],
            'is_current' => $viewer?->is($this->resource) ?? false,
            // What the screen offers; the server checks again.
            'can_manage' => $viewer instanceof User && GuardAdministrators::mayManage($viewer, $this->resource),
            'can_impersonate' => $viewer instanceof User && Impersonation::allows($viewer, $this->resource),
        ];
    }
}
