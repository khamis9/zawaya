<?php

namespace App\Actions\Profits;

use App\Enums\CostSource;
use App\Enums\LineSource;
use App\Models\Preform;
use App\Models\PreformLine;
use App\Models\User;
use App\Support\ActivityHistory;
use App\Support\CatalogLineCost;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Type a line's own (factory) cost, or take it back to the catalog's. A typed
 * cost stays through later edits of the preform; the line as it is now is
 * kept beside it, so a later change can be pointed out.
 */
class UpdateLineCost
{
    /**
     * @param  string|null  $cost  the typed amount; null goes back to the catalog cost
     */
    public static function handle(Preform $preform, PreformLine $line, ?string $cost, User $user): void
    {
        DB::transaction(function () use ($preform, $line, $cost, $user): void {
            // Saving the preform takes the same lock, so the line can't change underneath.
            $preform->refreshLocked();

            if ($preform->trashed() || $preform->isCancelled()) {
                throw ValidationException::withMessages(['cost' => __('profits.errors.cancelled')]);
            }

            /** @var PreformLine $line */
            $line = $preform->lines()->with(['pieces', 'furnitureModel.pieces'])->findOrFail($line->id);

            if ($line->source === LineSource::Supplier) {
                throw ValidationException::withMessages(['cost' => __('profits.errors.supplier_line')]);
            }

            $previous = $line->cost_total;
            $previousSource = $line->cost_source;

            $line->forceFill($cost === null
                ? CatalogLineCost::attributesFor($line) + ['cost_baseline' => null, 'cost_entered_at' => null, 'cost_entered_by' => null]
                : [
                    'cost_total' => Money::fromCents(Money::toCents($cost)),
                    'cost_source' => CostSource::Manual,
                    'cost_incomplete' => false,
                    'cost_baseline' => $line->costScope(),
                    'cost_entered_at' => now(),
                    'cost_entered_by' => $user->id,
                ])->save();

            // Saving the same amount again only confirms it for the line as it is.
            if ($line->cost_total === $previous && $line->cost_source === $previousSource) {
                return;
            }

            activity(ActivityHistory::PROFITS_LOG)
                ->performedOn($preform)
                ->event('line_cost_updated')
                ->withChanges([
                    'attributes' => ['line_cost' => $line->cost_total],
                    'old' => ['line_cost' => $previous],
                ])
                ->withProperties(['line' => $line->item_name, 'line_id' => $line->id])
                ->log('line_cost_updated');
        });
    }
}
