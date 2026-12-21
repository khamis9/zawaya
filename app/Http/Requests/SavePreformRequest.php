<?php

namespace App\Http\Requests;

use App\Actions\Preforms\PreformDraft;
use App\Actions\Preforms\PreparePreform;
use App\Enums\DiscountType;
use App\Enums\LineSource;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PermissionName;
use App\Enums\SaleUnit;
use App\Models\Customer;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\User;
use App\Support\CatalogLists;
use App\Support\PhotoRule;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use LogicException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Create or edit a preform. The rules check the shape of the input; prices,
 * limits and totals are worked out by PreparePreform.
 */
class SavePreformRequest extends FormRequest
{
    private const array MONEY = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'];

    /** Photos a line can hold. */
    public const int MAX_LINE_PHOTOS = 8;

    private ?PreformDraft $draft = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Without money (the factory's view, or no preforms.view) the prices,
     * discount and first payment the request sends are not theirs to set: each
     * keeps the value it has, or 0 on a new preform. The request isn't rejected.
     */
    protected function prepareForValidation(): void
    {
        if ($this->user()?->seesFactoryViewOnly() !== true) {
            return;
        }

        $preform = $this->preform();
        $savedLines = $preform === null ? collect() : $preform->lines()->with('pieces')->get()->keyBy('id');
        $firstPayment = $preform?->payments()->counted()->where('kind', PaymentKind::FirstPayment)->first();

        $lines = array_values((array) $this->input('lines', []));
        $this->merge([
            'discount_type' => $preform?->discount_type?->value,
            'discount_value' => $preform?->discount_value,
            'first_payment' => $firstPayment?->amount ?? '0',
            'lines' => array_map(function (mixed $line) use ($savedLines): mixed {
                if (! is_array($line)) {
                    return $line;
                }

                $saved = filled($line['id'] ?? null) ? $savedLines->get((int) $line['id']) : null;
                $line['unit_price'] = $saved?->unit_price ?? '0';

                if (array_key_exists('pieces', $line) && is_array($line['pieces'])) {
                    $line['pieces'] = array_map(function (mixed $row) use ($saved): mixed {
                        if (! is_array($row)) {
                            return $row;
                        }

                        $row['unit_price'] = $saved?->pieces->firstWhere('id', (int) ($row['line_piece_id'] ?? 0))?->unit_price ?? '0';

                        return $row;
                    }, array_values($line['pieces']));
                }

                return $line;
            }, $lines),
        ]);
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
            'lines.*.category' => ['nullable', app(CatalogLists::class)->categoryRule($preform?->lines()->pluck('category')->all() ?? [])],
            'lines.*.source' => ['nullable', Rule::enum(LineSource::class)],
            'lines.*.color' => ['nullable', 'string', 'max:120'],
            'lines.*.notes' => ['nullable', 'string', 'max:2000'],
            'lines.*.remarks' => ['nullable', 'string', 'max:2000'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'lines.*.unit_price' => ['required_if:lines.*.type,custom', ...self::MONEY],
            'lines.*.pieces' => ['nullable', 'array', 'max:40'],
            'lines.*.pieces.*.piece_id' => ['nullable', 'integer'],
            'lines.*.pieces.*.line_piece_id' => ['nullable', 'integer'],
            'lines.*.pieces.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'lines.*.pieces.*.unit_price' => self::MONEY,
            'lines.*.images' => ['nullable', 'array', 'max:'.self::MAX_LINE_PHOTOS],
            'lines.*.images.*' => [PhotoRule::make()],
            'lines.*.remove_images' => ['nullable', 'array'],
            'lines.*.remove_images.*' => ['integer'],
            // How many photos the browser sent: PHP silently drops files past max_file_uploads.
            'photo_count' => ['nullable', 'integer', 'min:0'],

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
            'lines.*.category' => __('fields.category'),
            'lines.*.source' => __('fields.made_by'),
            'lines.*.color' => __('fields.color'),
            'lines.*.notes' => __('fields.details'),
            'lines.*.remarks' => __('fields.notes'),
            'lines.*.quantity' => __('fields.quantity'),
            'lines.*.unit_price' => __('fields.price'),
            'lines.*.pieces' => __('fields.pieces'),
            'lines.*.pieces.*.quantity' => __('fields.quantity'),
            'lines.*.pieces.*.unit_price' => __('fields.price'),
            'lines.*.images' => __('fields.images'),
            'lines.*.images.*' => __('fields.photo'),
            'discount_type' => __('fields.discount'),
            'discount_value' => __('fields.discount'),
            'first_payment' => __('fields.first_payment'),
            'payment_method' => __('fields.payment_method'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.required' => __('preforms.errors.no_lines'),
            'lines.min' => __('preforms.errors.no_lines'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || ! $this->photosFit($validator)) {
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

    /**
     * New and removed photos per line, indexed like the submitted lines (and so
     * like the draft's lines, whatever was added, removed or reordered).
     *
     * @return list<array{images: list<UploadedFile>, remove_images: list<int>}>
     */
    public function lineImages(): array
    {
        return array_map(fn (int $index): array => [
            'images' => $this->filesOf($index),
            'remove_images' => $this->removalsOf($index),
        ], array_keys(array_values((array) $this->input('lines', []))));
    }

    /**
     * Every photo the browser sent must have arrived, and a line holds at most
     * MAX_LINE_PHOTOS (saved ones kept plus new ones).
     */
    private function photosFit(Validator $validator): bool
    {
        $lines = array_values((array) $this->input('lines', []));
        $received = array_sum(array_map(fn (int $index): int => count($this->filesOf($index)), array_keys($lines)));

        if ($this->filled('photo_count') && $this->integer('photo_count') !== $received) {
            $validator->errors()->add('lines', __('preforms.errors.photos_lost'));

            return false;
        }

        $preform = $this->preform();
        $saved = $preform === null ? collect() : $preform->lines()->with('media')->get()->keyBy('id');

        foreach ($lines as $index => $line) {
            /** @var PreformLine|null $existing */
            $existing = is_array($line) && filled($line['id'] ?? null) ? $saved->get((int) $line['id']) : null;
            $kept = $existing === null ? 0 : $existing->getMedia('images')
                ->reject(fn (Media $media): bool => in_array($media->id, $this->removalsOf($index), true))
                ->count();

            if ($kept + count($this->filesOf($index)) > self::MAX_LINE_PHOTOS) {
                $validator->errors()->add("lines.{$index}.images", __('preforms.errors.too_many_line_photos', ['max' => self::MAX_LINE_PHOTOS]));
            }
        }

        return $validator->errors()->isEmpty();
    }

    /**
     * @return list<UploadedFile>
     */
    private function filesOf(int $index): array
    {
        $files = $this->file("lines.{$index}.images", []);

        return array_values(is_array($files) ? $files : []);
    }

    /**
     * @return list<int>
     */
    private function removalsOf(int $index): array
    {
        $ids = $this->input("lines.{$index}.remove_images", []);

        return array_map(intval(...), array_values(is_array($ids) ? $ids : []));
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
