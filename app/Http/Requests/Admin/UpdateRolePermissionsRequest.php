<?php

namespace App\Http\Requests\Admin;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Spatie\Permission\Models\Role;

class UpdateRolePermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::enum(PermissionName::class)],
        ];
    }

    /**
     * The factory role never gets a permission that shows money.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $role = $this->route('role');

                if (! $role instanceof Role || $role->name !== RoleName::Factory->value) {
                    return;
                }

                $refused = array_values(array_intersect($this->permissions(), PermissionName::forbiddenForFactory()));

                if ($refused !== []) {
                    $validator->errors()->add('permissions', __('roles.errors.factory_forbidden', ['permissions' => implode(', ', $refused)]));
                }
            },
        ];
    }

    /**
     * @return list<string>
     */
    public function permissions(): array
    {
        /** @var list<string> $permissions */
        $permissions = array_values(array_unique($this->validated('permissions', [])));

        return $permissions;
    }
}
