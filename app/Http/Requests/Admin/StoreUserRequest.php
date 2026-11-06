<?php

namespace App\Http\Requests\Admin;

use App\Enums\Locale;
use App\Enums\RoleName;
use App\Models\User;
use App\Rules\PhoneNumber;
use App\Support\Phone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class, 'email')->ignore($this->targetUserId())],
            'phone' => ['nullable', 'string', 'max:30', new PhoneNumber],
            'role' => ['required', Rule::enum(RoleName::class)],
            'locale' => ['required', Rule::enum(Locale::class)],
            'is_active' => ['required', 'boolean'],
            ...$this->passwordRules(),
        ];
    }

    /**
     * @return array<string, array<mixed>>
     */
    protected function passwordRules(): array
    {
        return ['password' => ['required', 'string', Password::defaults()]];
    }

    protected function targetUserId(): ?int
    {
        return null;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('fields.name'),
            'email' => __('fields.email'),
            'phone' => __('fields.phone'),
            'role' => __('fields.role'),
            'locale' => __('fields.locale'),
            'is_active' => __('fields.is_active'),
            'password' => __('fields.password'),
        ];
    }

    /**
     * Validated profile attributes, with the phone normalized.
     *
     * @return array{name: string, email: string, phone: string|null, locale: string, is_active: bool}
     */
    public function profile(): array
    {
        return [
            'name' => (string) $this->validated('name'),
            'email' => mb_strtolower((string) $this->validated('email')),
            'phone' => Phone::normalize($this->validated('phone')),
            'locale' => (string) $this->validated('locale'),
            'is_active' => $this->boolean('is_active'),
        ];
    }

    public function role(): RoleName
    {
        return RoleName::from((string) $this->validated('role'));
    }
}
