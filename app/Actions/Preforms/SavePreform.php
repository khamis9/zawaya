<?php

namespace App\Actions\Preforms;

use App\Actions\ProductionOrders\RetireProductionOrders;
use App\Enums\PaymentKind;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\PreformLinePiece;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Create or update a preform with its lines and first payment, in one
 * transaction. An update is one activity entry (changed fields and a line-by-line
 * diff); the payment logs its own changes.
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

            if ($isNew) {
                $preform->number = TakePreformNumber::handle();
                $preform->created_by = $actor->id;
            } else {
                $preform->disableLogging();
            }

            $preform->fill($draft->attributes)->save();
            $preform->enableLogging();

            self::syncLines($preform, $draft);
            self::syncFirstPayment($preform, $draft, $actor);

            if (! $isNew) {
                self::logUpdate($preform, $before, $linesBefore);
            }

            return $preform;
        });
    }

    private static function syncLines(Preform $preform, PreformDraft $draft): void
    {
        $existing = $preform->lines()->get()->keyBy('id');
        $kept = [];
        $changed = [];

        foreach ($draft->lines as $data) {
            /** @var PreformLine $line */
            $line = $existing->get($data['id']) ?? $preform->lines()->make();
            $before = $line->exists ? self::scope($line) : null;
            $line->fill($data['attributes'])->save();
            $kept[] = $line->id;

            $line->pieces()->delete();
            $line->pieces()->createMany($data['pieces']);

            if ($before !== null && $before !== self::scope($line)) {
                $changed[] = $line->id;
            }
        }

        $removed = array_values($existing->keys()->map(fn (mixed $id): int => (int) $id)->diff($kept)->all());

        // Orders go first: deleting a line would detach them from it.
        RetireProductionOrders::handle($removed, __('production_orders.reasons.line_removed'));
        RetireProductionOrders::handle($changed, __('production_orders.reasons.line_changed'));

        $preform->lines()->whereIn('id', $removed)->delete();
    }

    /**
     * What a production order was made from: quantity, how it is sold and the pieces.
     */
    private static function scope(PreformLine $line): string
    {
        return json_encode([
            $line->quantity,
            $line->sale_unit?->value,
            $line->pieces()->get()
                ->map(fn (PreformLinePiece $piece): string => $piece->piece_name.':'.$piece->quantity)
                ->sort()
                ->values()
                ->all(),
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * Payments are never deleted: a first payment taken back stays at $0.
     */
    private static function syncFirstPayment(Preform $preform, PreformDraft $draft, User $actor): void
    {
        $first = $preform->payments()->where('kind', PaymentKind::FirstPayment)->first();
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

        $preform->payments()
            ->where('customer_id', '!=', $preform->customer_id)
            ->get()
            ->each->update(['customer_id' => $preform->customer_id]);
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
