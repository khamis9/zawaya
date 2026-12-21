<?php

namespace App\Actions\Preforms;

use App\Enums\CostSource;
use App\Enums\DiscountType;
use App\Enums\LineSource;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\SaleUnit;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\FurnitureModelPiece;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\PreformLinePiece;
use App\Support\CatalogLineCost;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Turn submitted preform input into a draft: snapshot names and categories,
 * fill blank prices from the catalog for the customer type, and calculate
 * every total here, so nothing the browser computed is trusted.
 *
 * Editing keeps the snapshots of lines whose model didn't change, so catalog
 * changes never alter an existing preform.
 *
 * Without `$catalogPrices` (a writer who may not see them) a blank price is an
 * error rather than filled from the catalog; saved prices are still kept.
 */
class PreparePreform
{
    /**
     * The largest amount a decimal(12,2) column holds, in cents.
     */
    private const int MAX_CENTS = 999_999_999_999;

    /** @var array<string, string> */
    private array $errors = [];

    /** @var Collection<int, FurnitureModel> */
    private Collection $models;

    /** @var Collection<int, PreformLine> */
    private Collection $existingLines;

    private function __construct(
        private readonly Customer $customer,
        private readonly ?Preform $preform,
        private readonly bool $catalogPrices,
    ) {}

    /**
     * @param  array<string, mixed>  $input  input that passed the request's rules
     * @return array{draft: PreformDraft|null, errors: array<string, string>}
     */
    public static function handle(array $input, Customer $customer, ?Preform $preform = null, bool $catalogPrices = true): array
    {
        return (new self($customer, $preform, $catalogPrices))->prepare($input);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{draft: PreformDraft|null, errors: array<string, string>}
     */
    private function prepare(array $input): array
    {
        /** @var list<array<string, mixed>> $lines */
        $lines = array_values($input['lines']);

        $this->loadModels($lines);
        $this->existingLines = $this->preform === null
            ? new Collection
            : $this->preform->lines()->with('pieces')->get()->keyBy('id')->toBase();

        $prepared = [];
        $subtotal = 0;

        foreach ($lines as $index => $line) {
            $result = $this->prepareLine($line, $index);
            $result['attributes'] += $this->costChanges($result);
            $prepared[] = $result;
            $subtotal += Money::toCents($result['attributes']['line_total']);
        }

        if ($subtotal > self::MAX_CENTS) {
            $this->errors['lines'] = __('preforms.errors.total_too_large');
        }

        $discountType = filled($input['discount_type'] ?? null) && filled($input['discount_value'] ?? null) && Money::toCents((string) $input['discount_value']) > 0
            ? DiscountType::from((string) $input['discount_type'])
            : null;
        $discountValue = $discountType === null ? null : Money::fromCents(Money::toCents((string) $input['discount_value']));
        $discount = $this->discountCents($discountType, $discountValue, $subtotal);
        $total = $subtotal - $discount;

        $firstPayment = Money::toCents(filled($input['first_payment'] ?? null) ? (string) $input['first_payment'] : '0');
        $method = filled($input['payment_method'] ?? null) ? PaymentMethod::from((string) $input['payment_method']) : null;

        $this->checkFirstPayment($firstPayment, $method, $total);
        $this->checkOrderDate((string) $input['order_date']);
        $this->checkCustomer();

        if ($this->errors !== []) {
            return ['draft' => null, 'errors' => $this->errors];
        }

        return [
            'draft' => new PreformDraft(
                attributes: [
                    'customer_id' => $this->customer->id,
                    'seller_id' => (int) $input['seller_id'],
                    'order_date' => $input['order_date'],
                    'delivery_date' => $input['delivery_date'],
                    'notes' => $input['notes'] ?? null,
                    'subtotal' => Money::fromCents($subtotal),
                    'discount_type' => $discountType,
                    'discount_value' => $discountValue,
                    'discount_amount' => Money::fromCents($discount),
                    'total' => Money::fromCents($total),
                ],
                lines: $prepared,
                firstPayment: Money::fromCents($firstPayment),
                paymentMethod: $method,
            ),
            'errors' => [],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function loadModels(array $lines): void
    {
        $ids = array_filter(array_map(
            fn (array $line): ?int => ($line['type'] ?? null) === 'catalog' ? (int) $line['furniture_model_id'] : null,
            $lines,
        ));

        $this->models = FurnitureModel::withTrashed()->with('pieces')->whereKey($ids)->get()->keyBy('id')->toBase();
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array{id: int|null, attributes: array<string, mixed>, pieces: list<array<string, mixed>>}
     */
    private function prepareLine(array $line, int $index): array
    {
        $id = filled($line['id'] ?? null) ? (int) $line['id'] : null;
        $existing = $id === null ? null : $this->existingLines->get($id);

        if ($id !== null && $existing === null) {
            $this->errors["lines.{$index}"] = __('preforms.errors.invalid_line');
        }

        $shared = [
            'source' => filled($line['source'] ?? null) ? LineSource::from((string) $line['source']) : ($existing->source ?? LineSource::Factory),
            'color' => $line['color'] ?? null,
            'notes' => $line['notes'] ?? null,
            'remarks' => $line['remarks'] ?? null,
            'position' => $index,
        ];

        if ($line['type'] === 'custom') {
            return $this->priced($id, $line, $shared + [
                'furniture_model_id' => null,
                'item_name' => $line['item_name'],
                'category' => filled($line['category'] ?? null) ? (string) $line['category'] : null,
                'sale_unit' => null,
            ], (string) $line['unit_price']);
        }

        /** @var FurnitureModel $model */
        $model = $this->models->get((int) $line['furniture_model_id']);
        $keepsSnapshot = $existing !== null && $existing->furniture_model_id === $model->id;
        $unit = SaleUnit::from((string) $line['sale_unit']);

        $shared += [
            'furniture_model_id' => $model->id,
            'item_name' => $keepsSnapshot ? $existing->item_name : $model->name,
            'category' => $keepsSnapshot ? $existing->category : $model->category,
            'sale_unit' => $unit,
        ];

        if ($unit === SaleUnit::Pieces) {
            return $this->pricedByPieces($id, $index, $line, $shared, $model, $keepsSnapshot ? $existing : null);
        }

        $price = filled($line['unit_price'] ?? null)
            ? (string) $line['unit_price']
            : ($keepsSnapshot ? $existing->unit_price : null) ?? ($this->catalogPrices ? $this->catalogSetPrice($model) : null);

        if ($price === null) {
            $this->errors["lines.{$index}.unit_price"] = __('preforms.errors.price_required');
        }

        return $this->priced($id, $line, $shared, $price ?? '0');
    }

    /**
     * The line's own cost, when saving has to change it. It never comes from
     * the request and is never sent back, so whoever saves (sales included)
     * neither sees nor sets it.
     *
     * A typed cost always stays. A catalog line that is unchanged keeps what
     * it has (the snapshot). Otherwise a factory-made catalog line takes the
     * catalog cost of now, and every other line has none: on a supplier or
     * mixed line the catalog cost would count the supplier's part twice.
     *
     * @param  array{id: int|null, attributes: array<string, mixed>, pieces: list<array<string, mixed>>}  $result
     * @return array<string, mixed>
     */
    private function costChanges(array $result): array
    {
        $existing = $result['id'] === null ? null : $this->existingLines->get($result['id']);

        if ($existing?->cost_source === CostSource::Manual) {
            return [];
        }

        $attributes = $result['attributes'];
        $modelId = $attributes['furniture_model_id'];

        if ($modelId === null || $attributes['source'] !== LineSource::Factory) {
            return CatalogLineCost::none();
        }

        $pieces = array_map(fn (array $piece): array => [
            'piece_id' => $piece['furniture_model_piece_id'],
            'quantity' => $piece['quantity'],
        ], $result['pieces']);

        $unchanged = $existing !== null
            && $existing->cost_source !== null
            && $existing->source === LineSource::Factory
            && $existing->furniture_model_id === $modelId
            && $existing->sale_unit === $attributes['sale_unit']
            && $existing->quantity === $attributes['quantity']
            && $this->pieceCounts($pieces) === $this->pieceCounts($existing->pieces->map(fn (PreformLinePiece $piece): array => [
                'piece_id' => $piece->furniture_model_piece_id,
                'quantity' => $piece->quantity,
            ])->all());

        if ($unchanged) {
            return [];
        }

        /** @var FurnitureModel $model */
        $model = $this->models->get($modelId);

        return CatalogLineCost::attributes(CatalogLineCost::for($model, $attributes['sale_unit'], $attributes['quantity'], $pieces));
    }

    /**
     * @param  array<array-key, array{piece_id: int|null, quantity: int}>  $pieces
     * @return list<string>
     */
    private function pieceCounts(array $pieces): array
    {
        $counts = array_map(fn (array $piece): string => ($piece['piece_id'] ?? 0).':'.$piece['quantity'], array_values($pieces));
        sort($counts);

        return $counts;
    }

    /**
     * A line priced as quantity × unit price.
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $attributes
     * @return array{id: int|null, attributes: array<string, mixed>, pieces: list<array<string, mixed>>}
     */
    private function priced(?int $id, array $line, array $attributes, string $price): array
    {
        $quantity = filled($line['quantity'] ?? null) ? (int) $line['quantity'] : 1;
        $unit = Money::toCents($price);

        return [
            'id' => $id,
            'attributes' => $attributes + [
                'quantity' => $quantity,
                'unit_price' => Money::fromCents($unit),
                'line_total' => Money::fromCents($unit * $quantity),
            ],
            'pieces' => [],
        ];
    }

    /**
     * A line priced as the sum of its pieces.
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $attributes
     * @return array{id: int|null, attributes: array<string, mixed>, pieces: list<array<string, mixed>>}
     */
    private function pricedByPieces(?int $id, int $index, array $line, array $attributes, FurnitureModel $model, ?PreformLine $existing): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = array_values($line['pieces'] ?? []);

        if ($rows === []) {
            $this->errors["lines.{$index}.pieces"] = __('preforms.errors.no_pieces');
        }

        $pieces = [];
        $seen = [];
        $lineTotal = 0;

        foreach ($rows as $row) {
            $snapshot = $this->existingPiece($row, $existing);
            // A piece may belong to another model than the line's own (a line can hold several models' pieces).
            $catalog = filled($row['piece_id'] ?? null)
                ? ($model->pieces->firstWhere('id', (int) $row['piece_id']) ?? FurnitureModelPiece::query()->find((int) $row['piece_id']))
                : null;

            if ($snapshot === null && $catalog === null) {
                $this->errors["lines.{$index}.pieces"] = __('preforms.errors.piece_not_in_model');

                continue;
            }

            $key = $snapshot->furniture_model_piece_id ?? $catalog->id ?? 'snapshot-'.$snapshot->id;

            if (in_array($key, $seen, true)) {
                $this->errors["lines.{$index}.pieces"] = __('preforms.errors.piece_not_in_model');

                continue;
            }

            $seen[] = $key;
            $price = filled($row['unit_price'] ?? null)
                ? (string) $row['unit_price']
                : $snapshot->unit_price ?? ($this->catalogPrices ? $catalog?->priceFor($this->customer->type) : null);

            if ($price === null) {
                $this->errors["lines.{$index}.pieces"] = __('preforms.errors.price_required');

                continue;
            }

            $quantity = (int) $row['quantity'];
            $unit = Money::toCents($price);
            $lineTotal += $unit * $quantity;

            $pieces[] = [
                'furniture_model_piece_id' => $snapshot->furniture_model_piece_id ?? $catalog->id ?? null,
                // The piece keeps its own model (the snapshot's, else the catalog piece's).
                'furniture_model_id' => $snapshot?->furniture_model_id ?? $catalog->furniture_model_id,
                'piece_name' => $snapshot->piece_name ?? $catalog->name ?? '',
                'size_type' => $snapshot !== null ? $snapshot->size_type : $catalog->size_type,
                'quantity' => $quantity,
                'unit_price' => Money::fromCents($unit),
                'line_total' => Money::fromCents($unit * $quantity),
            ];
        }

        if ($lineTotal > self::MAX_CENTS) {
            $this->errors["lines.{$index}.pieces"] = __('preforms.errors.total_too_large');
            $lineTotal = 0;
        }

        return [
            'id' => $id,
            'attributes' => $attributes + [
                'quantity' => 1,
                'unit_price' => null,
                'line_total' => Money::fromCents($lineTotal),
            ],
            'pieces' => $pieces,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function existingPiece(array $row, ?PreformLine $existing): ?PreformLinePiece
    {
        if ($existing === null) {
            return null;
        }

        if (filled($row['line_piece_id'] ?? null)) {
            return $existing->pieces->firstWhere('id', (int) $row['line_piece_id']);
        }

        return filled($row['piece_id'] ?? null)
            ? $existing->pieces->firstWhere('furniture_model_piece_id', (int) $row['piece_id'])
            : null;
    }

    /**
     * The full-set price for this customer, else the sum of the model's pieces.
     */
    private function catalogSetPrice(FurnitureModel $model): ?string
    {
        $setPrice = $model->setPriceFor($this->customer->type);

        if ($setPrice !== null) {
            return $setPrice;
        }

        $prices = $model->pieces
            ->map(fn (FurnitureModelPiece $piece): ?string => $piece->priceFor($this->customer->type))
            ->filter(fn (?string $price): bool => $price !== null);

        return $prices->isEmpty() ? null : Money::fromCents($prices->sum(fn (string $price): int => Money::toCents($price)));
    }

    private function discountCents(?DiscountType $type, ?string $value, int $subtotal): int
    {
        if ($type === null || $value === null) {
            return 0;
        }

        $tooMuch = $type === DiscountType::Percent
            ? Money::toCents($value) > 10000
            : Money::toCents($value) > $subtotal;

        if ($tooMuch) {
            $this->errors['discount_value'] = __('preforms.errors.discount_too_large');

            return 0;
        }

        return $type === DiscountType::Percent ? Money::percentOf($subtotal, $value) : Money::toCents($value);
    }

    /**
     * A new order date may not pass a payment already recorded. An unchanged
     * date is left alone, so older records stay editable.
     */
    private function checkOrderDate(string $orderDate): void
    {
        if ($this->preform !== null
            && $orderDate > $this->preform->order_date->toDateString()
            && $this->preform->hasPaymentDatedBefore($orderDate)) {
            $this->errors['order_date'] = __('preforms.errors.order_date_after_payment');
        }
    }

    private function checkCustomer(): void
    {
        if ($this->preform === null || $this->preform->customer_id === $this->customer->id) {
            return;
        }

        if ($this->preform->hasTransfers()) {
            $this->errors['customer_id'] = __('preforms.errors.customer_has_transfers');
        } elseif ($this->preform->sharesAccountPayment()) {
            $this->errors['customer_id'] = __('preforms.errors.customer_has_account_payment');
        }
    }

    private function checkFirstPayment(int $firstPayment, ?PaymentMethod $method, int $total): void
    {
        // Instalments and transfers in count against the total too (voided
        // payments, including a voided first payment, don't).
        $otherPayments = $this->preform === null ? 0 : $this->preform->payments()
            ->counted()
            ->where('kind', '!=', PaymentKind::FirstPayment)
            ->get()
            ->sum(fn (Payment $payment): int => $payment->signedCents());

        if ($firstPayment + $otherPayments > $total) {
            $this->errors['first_payment'] = __('preforms.errors.payment_too_large');
        }

        if ($firstPayment > 0 && $method === null) {
            $this->errors['payment_method'] = __('preforms.errors.payment_method_required');
        }
    }
}
