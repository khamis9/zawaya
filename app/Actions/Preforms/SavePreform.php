<?php

namespace App\Actions\Preforms;

use App\Actions\Media\CopyLinePhotos;
use App\Actions\Media\SyncImages;
use App\Actions\ProductionOrders\FlagOrdersForReview;
use App\Actions\ProductionOrders\RetireProductionOrders;
use App\Enums\PaymentKind;
use App\Enums\SupplierOrderStatus;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\PreformLinePiece;
use App\Models\ProductionOrder;
use App\Models\SupplierOrderLine;
use App\Models\User;
use App\Support\LineScope;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Create or update a preform with its lines and first payment, in one
 * transaction. An update is one activity entry (changed fields and a line-by-line
 * diff); the payment logs its own changes. A change of customer also moves what
 * was recorded for the preform (MoveRecordsToCustomer).
 *
 * Line ids survive an edit, so production orders stay linked to their lines.
 * Line photos changed later are copied onto the line's draft orders; a sent
 * order is left alone and flagged for review instead (FlagOrdersForReview).
 */
class SavePreform
{
    /**
     * @param  list<array{images: list<UploadedFile>, remove_images: list<int>}>  $lineImages  per line, indexed like the draft's lines
     */
    public static function handle(?Preform $preform, PreformDraft $draft, User $actor, array $lineImages = []): Preform
    {
        return DB::transaction(function () use ($preform, $draft, $actor, $lineImages): Preform {
            $isNew = $preform === null;
            $preform ??= new Preform;
            $before = $isNew ? [] : Preform::extractChanges($preform);
            $linesBefore = $isNew ? [] : self::lineSnapshots($preform);
            $customerBefore = $isNew ? null : $preform->customer_id;

            if ($isNew) {
                $preform->number = TakePreformNumber::handle();
                $preform->created_by = $actor->id;
            } else {
                self::ensurePaymentsFit($preform, $draft);
                self::ensureDatesFit($preform, $draft);
                self::ensureCustomerCanChange($preform, $draft);
                $preform->disableLogging();
            }

            $preform->fill($draft->attributes)->save();
            $preform->enableLogging();

            self::syncLines($preform, $draft, $actor, $lineImages);
            self::syncFirstPayment($preform, $draft, $actor);

            if ($customerBefore !== null && $customerBefore !== $preform->customer_id) {
                MoveRecordsToCustomer::handle(
                    $preform,
                    Customer::withTrashed()->findOrFail($customerBefore),
                    Customer::withTrashed()->findOrFail($preform->customer_id),
                );
            }

            if (! $isNew) {
                self::logUpdate($preform, $before, $linesBefore);
            }

            return $preform;
        });
    }

    /**
     * PreparePreform checked the first payment against the new total before
     * the transaction; an instalment recorded since then would let the two
     * add up past it. Checked again here, with the preform row locked by the
     * caller (RecordPayment takes the same lock).
     */
    private static function ensurePaymentsFit(Preform $preform, PreformDraft $draft): void
    {
        $otherPayments = $preform->payments()
            ->counted()
            ->where('kind', '!=', PaymentKind::FirstPayment)
            ->get()
            ->sum(fn (Payment $payment): int => $payment->signedCents());

        if (Money::toCents($draft->firstPayment) + $otherPayments > Money::toCents((string) $draft->attributes['total'])) {
            throw ValidationException::withMessages(['first_payment' => __('preforms.errors.payment_too_large')]);
        }
    }

    /**
     * The order date and the customer are checked again under the same lock: a
     * payment or a move recorded since PreparePreform ran would be missed.
     */
    private static function ensureDatesFit(Preform $preform, PreformDraft $draft): void
    {
        $orderDate = (string) $draft->attributes['order_date'];

        if ($orderDate > $preform->order_date->toDateString() && $preform->hasPaymentDatedBefore($orderDate)) {
            throw ValidationException::withMessages(['order_date' => __('preforms.errors.order_date_after_payment')]);
        }
    }

    private static function ensureCustomerCanChange(Preform $preform, PreformDraft $draft): void
    {
        if ((int) $draft->attributes['customer_id'] === $preform->customer_id) {
            return;
        }

        if ($preform->hasTransfers()) {
            throw ValidationException::withMessages(['customer_id' => __('preforms.errors.customer_has_transfers')]);
        }

        if ($preform->sharesAccountPayment()) {
            throw ValidationException::withMessages(['customer_id' => __('preforms.errors.customer_has_account_payment')]);
        }
    }

    /**
     * @param  list<array{images: list<UploadedFile>, remove_images: list<int>}>  $lineImages
     */
    private static function syncLines(Preform $preform, PreformDraft $draft, User $actor, array $lineImages): void
    {
        $existing = $preform->lines()->get()->keyBy('id');
        $kept = [];
        /** @var list<array{0: PreformLine, 1: array{quantity: int, sale_unit: string|null, pieces: array<string, int>, photos: list<int>}}> $changed */
        $changed = [];

        foreach ($draft->lines as $position => $data) {
            /** @var PreformLine $line */
            $line = $existing->get($data['id']) ?? $preform->lines()->make();
            $before = $line->exists ? LineScope::of($line) : null;
            $line->fill($data['attributes'])->save();
            $kept[] = $line->id;

            $line->pieces()->delete();
            $line->pieces()->createMany($data['pieces']);

            self::syncPhotos($line, $lineImages[$position] ?? null, $actor);

            if ($before !== null && ! LineScope::same($before, LineScope::of($line))) {
                $changed[] = [$line, $before];
            }
        }

        $removed = array_values($existing->keys()->map(fn (mixed $id): int => (int) $id)->diff($kept)->all());

        // A removed line's orders no longer apply. Orders go first: deleting a
        // line would detach them from it.
        RetireProductionOrders::handle($preform, $removed, __('production_orders.reasons.line_removed'), $actor->id);

        // A changed line's orders stay with the factory, flagged for review.
        foreach ($changed as [$line, $before]) {
            FlagOrdersForReview::handle($line, $before);
        }

        // One by one, so each removed line's photos go with it (orders keep their copies).
        $existing->only($removed)->each->delete();
    }

    /**
     * Add and remove a line's photos, then bring the change onto the line's
     * draft production orders and onto the supplier order lines not sent yet.
     * Sent orders keep theirs: the review flag tells the showroom the line
     * changed, and a supplier only gets a change when the order is sent again.
     *
     * @param  array{images: list<UploadedFile>, remove_images: list<int>}|null  $images
     */
    private static function syncPhotos(PreformLine $line, ?array $images, User $actor): void
    {
        if ($images === null || ($images['images'] === [] && $images['remove_images'] === [])) {
            return;
        }

        $before = $line->media()->where('collection_name', 'images')->pluck('id')->map(intval(...))->all();

        if (SyncImages::handle($line, $images['images'], $images['remove_images']) === null) {
            return;
        }

        $after = $line->media()->where('collection_name', 'images')->get();
        $added = $after->reject(fn (Media $media): bool => in_array($media->id, $before, true));
        $removedIds = array_values(array_diff($before, $after->pluck('id')->all()));

        SupplierOrderLine::query()
            ->where('preform_line_id', $line->id)
            ->whereHas('order', fn ($order) => $order->where('status', SupplierOrderStatus::Ordered)->whereNull('sent_at'))
            ->get()
            ->each(fn (SupplierOrderLine $orderLine) => CopyLinePhotos::handle($orderLine, $added, $removedIds));

        ProductionOrder::query()
            ->where('preform_line_id', $line->id)
            ->whereNull('sent_at')
            ->whereNull('cancelled_at')
            ->get()
            ->each(function (ProductionOrder $order) use ($added, $removedIds, $actor): void {
                $change = CopyLinePhotos::handle($order, $added, $removedIds);

                if ($change === null) {
                    return;
                }

                activity('production_orders')
                    ->performedOn($order)
                    ->causedBy($actor)
                    ->event('updated')
                    ->withChanges(['attributes' => ['images' => $change['new']], 'old' => ['images' => $change['old']]])
                    ->log('updated');
            });
    }

    /**
     * Payments are never deleted: a first payment taken back stays at $0. A
     * voided one stays as it was, and a new first payment can be entered.
     */
    private static function syncFirstPayment(Preform $preform, PreformDraft $draft, User $actor): void
    {
        $first = $preform->payments()->counted()->where('kind', PaymentKind::FirstPayment)->first();
        $hasAmount = $draft->firstPayment !== '0.00';
        $orderDate = $draft->attributes['order_date'];

        if ($first === null && $hasAmount) {
            $preform->payments()->create([
                'customer_id' => $preform->customer_id,
                'kind' => PaymentKind::FirstPayment,
                'amount' => $draft->firstPayment,
                'method' => $draft->paymentMethod,
                'paid_on' => $orderDate,
                'received_by' => $actor->id,
            ]);
        }

        $first?->update([
            'amount' => $draft->firstPayment,
            'method' => $draft->paymentMethod ?? $first->method,
            'paid_on' => $orderDate,
        ]);
    }

    /**
     * What each line says, keyed by id, for the activity diff.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function lineSnapshots(Preform $preform): array
    {
        return $preform->lines()->with(['pieces', 'media'])->get()
            ->mapWithKeys(fn (PreformLine $line): array => [$line->id => [
                'name' => $line->item_name,
                'category' => $line->category,
                'sale_unit' => $line->sale_unit?->value,
                'source' => $line->source->value,
                'pieces' => $line->pieces
                    ->map(fn (PreformLinePiece $piece): string => $piece->quantity.' × '.$piece->piece_name.' @ $'.$piece->unit_price)
                    ->implode(', '),
                'quantity' => $line->quantity,
                'unit_price' => $line->unit_price,
                'color' => $line->color,
                'notes' => $line->notes,
                'remarks' => $line->remarks,
                'line_total' => $line->line_total,
                'images' => $line->getMedia('images')->pluck('name')->implode(', ') ?: null,
            ]])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<int, array<string, mixed>>  $linesBefore
     */
    private static function logUpdate(Preform $preform, array $before, array $linesBefore): void
    {
        $after = Preform::extractChanges($preform->refresh());
        $changes = ['attributes' => [], 'old' => []];

        foreach ($after as $field => $value) {
            if (($before[$field] ?? null) !== $value) {
                $changes['attributes'][$field] = $value;
                $changes['old'][$field] = $before[$field] ?? null;
            }
        }

        $linesAfter = self::lineSnapshots($preform);
        $newLines = [];
        $oldLines = [];

        foreach (array_unique([...array_keys($linesBefore), ...array_keys($linesAfter)]) as $id) {
            if (($linesBefore[$id] ?? null) !== ($linesAfter[$id] ?? null)) {
                $newLines[$id] = $linesAfter[$id] ?? null;
                $oldLines[$id] = $linesBefore[$id] ?? null;
            }
        }

        if ($newLines !== []) {
            $changes['attributes']['lines'] = $newLines;
            $changes['old']['lines'] = $oldLines;
        }

        if ($changes['attributes'] === []) {
            return;
        }

        activity('preforms')
            ->performedOn($preform)
            ->event('updated')
            ->withChanges($changes)
            ->log('updated');
    }
}
