<?php

namespace App\Actions\Preforms;

use App\Actions\ProductionOrders\FlagOrdersForReview;
use App\Actions\ProductionOrders\RetireProductionOrders;
use App\Enums\PaymentKind;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\PreformLinePiece;
use App\Models\User;
use App\Support\LineScope;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Create or update a preform with its lines and first payment, in one
 * transaction. An update is one activity entry (changed fields and a line-by-line
 * diff); the payment logs its own changes. A change of customer also moves what
 * was recorded for the preform (MoveRecordsToCustomer).
 *
 * Line ids survive an edit, so production orders stay linked to their lines.
 */
class SavePreform
{
    public static function handle(?Preform $preform, PreformDraft $draft, User $actor): Preform
    {
        return DB::transaction(function () use ($preform, $draft, $actor): Preform {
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

            self::syncLines($preform, $draft, $actor);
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
        if ((int) $draft->attributes['customer_id'] !== $preform->customer_id && $preform->hasTransfers()) {
            throw ValidationException::withMessages(['customer_id' => __('preforms.errors.customer_has_transfers')]);
        }
    }

    private static function syncLines(Preform $preform, PreformDraft $draft, User $actor): void
    {
        $existing = $preform->lines()->get()->keyBy('id');
        $kept = [];
        /** @var list<array{0: PreformLine, 1: array{quantity: int, sale_unit: string|null, pieces: array<string, int>}}> $changed */
        $changed = [];

        foreach ($draft->lines as $data) {
            /** @var PreformLine $line */
            $line = $existing->get($data['id']) ?? $preform->lines()->make();
            $before = $line->exists ? LineScope::of($line) : null;
            $line->fill($data['attributes'])->save();
            $kept[] = $line->id;

            $line->pieces()->delete();
            $line->pieces()->createMany($data['pieces']);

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

        $preform->lines()->whereIn('id', $removed)->delete();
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
        return $preform->lines()->with('pieces')->get()
            ->mapWithKeys(fn (PreformLine $line): array => [$line->id => [
                'name' => $line->item_name,
                'sale_unit' => $line->sale_unit?->value,
                'pieces' => $line->pieces
                    ->map(fn (PreformLinePiece $piece): string => $piece->quantity.' × '.$piece->piece_name.' @ $'.$piece->unit_price)
                    ->implode(', '),
                'quantity' => $line->quantity,
                'unit_price' => $line->unit_price,
                'color' => $line->color,
                'notes' => $line->notes,
                'line_total' => $line->line_total,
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
