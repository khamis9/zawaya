<?php

namespace App\Http\Requests;

use App\Enums\CustomerType;
use App\Models\Customer;
use App\Rules\PhoneNumber;
use App\Support\Phone;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create or update a customer. A phone already used by another customer is
 * rejected unless the user confirms (`allow_duplicate_phone`), since family
 * members often share one number.
 */
class SaveCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|Closure|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['required', 'string', 'max:30', new PhoneNumber, $this->uniquePhone()],
            'phone_secondary' => ['nullable', 'string', 'max:30', new PhoneNumber, $this->differentFromPrimary(), $this->uniquePhone()],
            'area_id' => ['required', 'integer', Rule::exists('areas', 'id')],
            'address' => ['nullable', 'string', 'max:500'],
            'floor' => ['nullable', 'string', 'max:40'],
            'type' => ['required', Rule::enum(CustomerType::class)],
            'company_name' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'allow_duplicate_phone' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('fields.name'),
            'phone' => __('fields.phone'),
            'phone_secondary' => __('fields.phone_secondary'),
            'area_id' => __('fields.area'),
            'address' => __('fields.address'),
            'floor' => __('fields.floor'),
            'type' => __('fields.customer_type'),
            'company_name' => __('fields.company_name'),
            'notes' => __('fields.notes'),
        ];
    }

    /**
     * Validated attributes with phones normalized.
     *
     * @return array<string, mixed>
     */
    public function attributesForModel(): array
    {
        $data = $this->safe()->except('allow_duplicate_phone');
        $data['phone'] = Phone::normalize($data['phone']);
        $data['phone_secondary'] = Phone::normalize($data['phone_secondary'] ?? null);

        return $data;
    }

    /**
     * Reject a phone that belongs to another customer, unless confirmed.
     */
    private function uniquePhone(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($this->boolean('allow_duplicate_phone') || ! is_string($value)) {
                return;
            }

            $owner = self::customersWithPhone(Phone::normalize($value), $this->customerId())->first();

            if ($owner !== null) {
                $fail(__($owner->trashed() ? 'customers.duplicate_phone_archived' : 'customers.duplicate_phone', ['name' => $owner->name]));
            }
        };
    }

    private function differentFromPrimary(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && Phone::normalize($value) === Phone::normalize((string) $this->input('phone'))) {
                $fail(__('customers.same_phone_twice'));
            }
        };
    }

    private function customerId(): ?int
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer ? $customer->id : null;
    }

    /**
     * Customers (archived ones included, current ones first) using the phone as
     * their primary or secondary number.
     *
     * @return Builder<Customer>
     */
    public static function customersWithPhone(?string $phone, ?int $ignoreId = null): Builder
    {
        return Customer::withTrashed()
            ->when($phone === null, fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->where(fn (Builder $query) => $query->where('phone', $phone)->orWhere('phone_secondary', $phone))
            ->when($ignoreId !== null, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->orderByRaw('deleted_at IS NOT NULL')
            ->orderBy('name');
    }
}
