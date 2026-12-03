<?php

namespace App\Actions\SupplierOrders;

use App\Actions\Media\CopyLinePhotos;
use App\Actions\Media\SyncImages;
use App\Enums\SupplierOrderStatus;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\Supplier;
use App\Models\SupplierItem;
use App\Models\SupplierOrder;
use App\Models\SupplierOrderLine;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Create or update a supplier order with its lines. Every figure is worked out
 * here in integer cents (a line is quantity × unit price, the total is the sum
 * of the lines); what the browser sends as totals is never used. A line without
 * a buy price yet counts $0. The supplier row is locked so the balance can't
 * move under a payment being checked.
 *
 * A line bought for a preform line takes a copy of its photos, and one filled
 * from the supplier's catalog a copy of the item's; both can then be added to
 * or removed from by hand.
 *
 * An update is one activity entry: the changed fields plus a `lines` map
 * (line id → snapshot, null when added or removed). A change to what the
 * supplier was sent flags a sent order "updated after sending"; moving it to
 * another supplier makes it "not sent" again.
 */
class SaveSupplierOrder
{
    /** The largest amount that fits decimal(12,2). */
    public const int MAX_CENTS = 999_999_999_999;

    /** Fields of an order, and of a line, that are on what the supplier receives. */
    private const array SENT_FIELDS = ['supplier_id', 'ordered_on', 'expected_on'];

    private const array SENT_LINE_FIELDS = ['name', 'details', 'quantity', 'images'];

    /**
     * Optional line keys: `preform_line_id`, `supplier_item_id`, `details`
     * (absent on an existing line: unchanged), `images` and `remove_images`.
     *
     * @param  array{supplier_id: int, customer_id: int|null, preform_id: int|null, ordered_on: string, expected_on: string|null, voucher_number: string|null, notes: string|null}  $attributes
     * @param  list<array{id: int|null, description: string, quantity: int, unit_price: string|null, preform_line_id?: int|null, supplier_item_id?: int|null, details?: string|null, images?: list<UploadedFile>, remove_images?: list<int>}>  $lines
     */
    public static function handle(?SupplierOrder $order, array $attributes, array $lines, User $actor): SupplierOrder
    {
        return DB::transaction(function () use ($order, $attributes, $lines, $actor): SupplierOrder {
            $isNew = $order === null;

            // A preform brings its customer with it. It is locked first, before
            // any supplier or order, so a change of its customer can't slip in
            // between (that change locks the preform, then its orders).
            if ($attributes['preform_id'] !== null) {
                $attributes['customer_id'] = Preform::withTrashed()->lockForUpdate()->findOrFail($attributes['preform_id'])->customer_id;
            }

            // Both balances change when an order moves to another supplier:
            // lock the old and the new one, in id order, before the order.
            $supplierIds = collect([
                $attributes['supplier_id'],
                $isNew ? null : SupplierOrder::withTrashed()->whereKey($order->id)->value('supplier_id'),
            ])->filter()->unique()->sort()->values();

            foreach ($supplierIds as $supplierId) {
                Supplier::withTrashed()->lockForUpdate()->findOrFail($supplierId);
            }

            $order = $isNew ? new SupplierOrder : SupplierOrder::withTrashed()->lockForUpdate()->findOrFail($order->id);

            // Received or cancelled meanwhile: no longer editable.
            if (! $isNew && ! $order->isEditable()) {
                throw ValidationException::withMessages(['supplier_id' => __('supplier_orders.errors.read_only')]);
            }
            $before = $isNew ? [] : SupplierOrder::extractChanges($order);
            $linesBefore = $isNew ? [] : self::snapshots($order);

            $prepared = self::prepare($lines);

            $order->fill($attributes);
            $order->total = Money::fromCents($prepared['total']);

            if ($isNew) {
                $order->status = SupplierOrderStatus::Ordered;
                $order->created_by = $actor->id;
            } else {
                $order->disableLogging();
            }

            $order->save();
            $order->enableLogging();

            self::syncLines($order, $prepared['lines']);

            if (! $isNew) {
                self::logUpdate($order, $before, $linesBefore);
            }

            return $order->load(['supplier', 'customer', 'preform', 'lines']);
        });
    }

    /**
     * The lines with their totals, and the order total, in cents.
     *
     * @template TLine of array{quantity: int, unit_price: string|null}
     *
     * @param  list<TLine>  $lines
     * @return array{lines: list<array<string, mixed>>, total: int}
     */
    public static function prepare(array $lines): array
    {
        $prepared = [];
        $total = 0;

        foreach ($lines as $line) {
            $unit = filled($line['unit_price']) ? Money::toCents($line['unit_price']) : null;
            $lineTotal = ($unit ?? 0) * $line['quantity'];
            $total += $lineTotal;

            $prepared[] = [
                ...$line,
                'unit_price' => $unit === null ? null : Money::fromCents($unit),
                'line_total' => Money::fromCents($lineTotal),
            ];
        }

        return ['lines' => $prepared, 'total' => $total];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private static function syncLines(SupplierOrder $order, array $lines): void
    {
        $existing = $order->lines()->get()->keyBy('id');
        $kept = [];

        foreach ($lines as $position => $data) {
            /** @var SupplierOrderLine $line */
            $line = $existing->get($data['id']) ?? $order->lines()->make();
            $previousPreformLine = $line->preform_line_id;
            $previousItem = $line->supplier_item_id;

            $line->fill([
                'position' => $position,
                'description' => $data['description'],
                'quantity' => $data['quantity'],
                'unit_price' => $data['unit_price'],
                'line_total' => $data['line_total'],
                ...array_intersect_key($data, array_flip(['preform_line_id', 'supplier_item_id', 'details'])),
            ])->save();
            $kept[] = $line->id;

            self::copyPhotos($line, $previousPreformLine, $previousItem);
            SyncImages::handle($line, $data['images'] ?? [], $data['remove_images'] ?? []);
        }

        // One by one, so a removed line's photos go with it.
        $order->lines()->whereNotIn('id', $kept)->get()->each->delete();
        $order->unsetRelation('lines');
    }

    /**
     * Copy the photos of a newly linked preform line or catalog item, dropping
     * the copies of the one it replaces.
     */
    private static function copyPhotos(SupplierOrderLine $line, ?int $previousPreformLine, ?int $previousItem): void
    {
        if ($line->preform_line_id !== $previousPreformLine) {
            if ($previousPreformLine !== null) {
                CopyLinePhotos::forget($line, CopyLinePhotos::SOURCE);
            }

            if ($line->preform_line_id !== null) {
                CopyLinePhotos::handle($line, PreformLine::query()->findOrFail($line->preform_line_id)->getMedia('images'));
            }
        }

        if ($line->supplier_item_id !== $previousItem) {
            if ($previousItem !== null) {
                CopyLinePhotos::forget($line, CopyLinePhotos::ITEM_SOURCE);
            }

            if ($line->supplier_item_id !== null) {
                CopyLinePhotos::handle($line, SupplierItem::query()->findOrFail($line->supplier_item_id)->getMedia('images'), source: CopyLinePhotos::ITEM_SOURCE);
            }
        }
    }

    /**
     * Each line as the timeline shows it, keyed by line id.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function snapshots(SupplierOrder $order): array
    {
        return $order->lines()->with('media')->get()->mapWithKeys(fn (SupplierOrderLine $line): array => [$line->id => [
            'name' => $line->description,
            'details' => $line->details,
            'quantity' => $line->quantity,
            'unit_price' => $line->unit_price,
            'line_total' => $line->line_total,
            'images' => $line->getMedia('images')->pluck('name')->implode(', ') ?: null,
        ]])->all();
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<int, array<string, mixed>>  $linesBefore
     */
    private static function logUpdate(SupplierOrder $order, array $before, array $linesBefore): void
    {
        $after = SupplierOrder::extractChanges($order->refresh());
        $changes = ['attributes' => [], 'old' => []];

        foreach ($after as $field => $value) {
            if (($before[$field] ?? null) !== $value) {
                $changes['attributes'][$field] = $value;
                $changes['old'][$field] = $before[$field] ?? null;
            }
        }

        $linesAfter = self::snapshots($order);

        if ($linesAfter !== $linesBefore) {
            $changes['attributes']['lines'] = $linesAfter;
            $changes['old']['lines'] = $linesBefore;
        }

        if ($changes['attributes'] === []) {
            return;
        }

        activity('supplier_orders')
            ->performedOn($order)
            ->event('updated')
            ->withChanges($changes)
            ->log('updated');

        self::markOutdated($order, $changes, $linesBefore, $linesAfter);
    }

    /**
     * @param  array{attributes: array<string, mixed>, old: array<string, mixed>}  $changes
     * @param  array<int, array<string, mixed>>  $linesBefore
     * @param  array<int, array<string, mixed>>  $linesAfter
     */
    private static function markOutdated(SupplierOrder $order, array $changes, array $linesBefore, array $linesAfter): void
    {
        if (! $order->isSent()) {
            return;
        }

        // The new supplier never got it.
        if (array_key_exists('supplier_id', $changes['attributes'])) {
            $order->sent_at = null;
            $order->sent_by = null;
            $order->updated_after_sending_at = null;
            $order->saveQuietly();

            return;
        }

        $sentView = fn (array $lines): array => array_map(
            fn (array $line): array => array_intersect_key($line, array_flip(self::SENT_LINE_FIELDS)),
            $lines,
        );

        if (array_intersect(self::SENT_FIELDS, array_keys($changes['attributes'])) !== [] || $sentView($linesBefore) !== $sentView($linesAfter)) {
            $order->updated_after_sending_at = now();
            $order->saveQuietly();
        }
    }
}
