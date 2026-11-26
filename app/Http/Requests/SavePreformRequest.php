<?php

namespace App\Http\Requests;

use App\Actions\Preforms\PreformDraft;
use App\Actions\Preforms\PreparePreform;
use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Enums\PermissionName;
use App\Enums\SaleUnit;
use App\Models\Customer;
use App\Models\Preform;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use LogicException;

/**
 * Create or edit a preform. The rules check the shape of the input; prices,
 * limits and totals are worked out by PreparePreform.
 */
class SavePreformRequest extends FormRequest
{
    private const array MONEY = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'];

    private ?PreformDraft $draft = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $preform = $this->preform();
        $ownModels = $preform === null ? [] : $preform->lines()->whereNotNull('furniture_model_id')->pluck('furniture_model_id')->all();

        return [
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where(
                fn ($query) => $query->whereNull('deleted_at')->orWhere('id', $preform->customer_id ?? 0),
            )],
            // Only people who may write preforms; an existing preform keeps its seller.
            'seller_id' => ['required', 'integer', function (string $attribute, mixed $value, Closure $fail) use ($preform): void {
                $allowed = (int) $value === ($preform->seller_id ?? 0)
                    || User::query()->sellers()->whereKey((int) $value)->exists();

                if (! $allowed) {
                    $fail('validation.exists')->translate();
                }
            }],
            'order_date' => ['required', 'date_format:Y-m-d'],
            'delivery_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:order_date'],
            'notes' => ['nullable', 'string', 'max:2000'],

            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.id' => ['nullable', 'integer'],
            'lines.*.type' => ['required', Rule::in(['catalog', 'custom'])],
            'lines.*.furniture_model_id' => ['required_if:lines.*.type,catalog', 'nullable', 'integer', Rule::exists('furniture_models', 'id')->where(
                fn ($query) => $query->whereNull('deleted_at')->orWhereIn('id', $ownModels),
            )],
            'lines.*.sale_unit' => ['required_if:lines.*.type,catalog', 'nullable', Rule::enum(SaleUnit::class)],
            'lines.*.item_name' => ['required_if:lines.*.type,custom', 'nullable', 'string', 'max:200'],
            'lines.*.color' => ['nullable', 'string', 'max:120'],
            'lines.*.notes' => ['nullable', 'string', 'max:2000'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'lines.*.unit_price' => ['required_if:lines.*.type,custom', ...self::MONEY],
            'lines.*.pieces' => ['nullable', 'array', 'max:40'],
            'lines.*.pieces.*.piece_id' => ['nullable', 'integer'],
            'lines.*.pieces.*.line_piece_id' => ['nullable', 'integer'],
            'lines.*.pieces.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'lines.*.pieces.*.unit_price' => self::MONEY,

            'discount_type' => ['nullable', Rule::enum(DiscountType::class)],
            'discount_value' => self::MONEY,
            'first_payment' => self::MONEY,
            'payment_method' => ['nullable', Rule::enum(PaymentMethod::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'customer_id' => __('fields.customer'),
            'seller_id' => __('fields.seller'),
            'order_date' => __('fields.order_date'),
            'delivery_date' => __('fields.delivery_date'),
            'notes' => __('fields.notes'),
            'lines' => __('preforms.lines'),
            'lines.*.furniture_model_id' => __('fields.model'),
            'lines.*.sale_unit' => __('preforms.sold_as'),
            'lines.*.item_name' => __('fields.item_name'),
            'lines.*.color' => __('fields.color'),
            'lines.*.notes' => __('fields.notes'),
            'lines.*.quantity' => __('fields.quantity'),
            'lines.*.unit_price' => __('fields.price'),
            'lines.*.pieces' => __('fields.pieces'),
            'lines.*.pieces.*.quantity' => __('fields.quantity'),
            'lines.*.pieces.*.unit_price' => __('fields.price'),
            'discount_type' => __('fields.discount'),
            'discount_value' => __('fields.discount'),
            'first_payment' => __('fields.first_payment'),
            'payment_method' => __('fields.payment_method'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $customer = Customer::withTrashed()->findOrFail($this->integer('customer_id'));
                // Blank prices are filled from the catalog only for people who may
                // see its prices; otherwise saving would reveal them.
                $result = PreparePreform::handle(
                    $this->all(),
                    $customer,
                    $this->preform(),
                    catalogPrices: (bool) $this->user()?->can(PermissionName::ModelsView->value),
                );

                foreach ($result['errors'] as $field => $message) {
                    $validator->errors()->add($field, $message);
                }

                $this->draft = $result['draft'];
            },
        ];
    }

    public function draft(): PreformDraft
    {
        return $this->draft ?? throw new LogicException('The request has not been validated.');
    }

    private function preform(): ?Preform
    {
        $preform = $this->route('preform');

        return $preform instanceof Preform ? $preform : null;
    }
}
