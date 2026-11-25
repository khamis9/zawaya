<?php

namespace App\Http\Resources;

use App\Actions\Catalog\SaveFurnitureModel;
use App\Enums\PermissionName;
use App\Models\Area;
use App\Models\Customer;
use App\Models\FurnitureModel;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\ShowroomDisplayItem;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\SupplierOrder;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/**
 * One entry of an activity timeline: who did what, when, and which fields
 * changed (old → new), with ids and phones turned into readable values.
 *
 * Cost prices are left out for viewers without `models.view_cost`.
 *
 * @mixin Activity
 */
class ActivityResource extends JsonResource
{
    /**
     * Fields holding phone numbers (shown formatted).
     *
     * @var list<string>
     */
    private const array PHONE_FIELDS = ['phone', 'phone_secondary'];

    /**
     * Fields only shown to users who may see cost prices.
     *
     * @var list<string>
     */
    private const array COST_FIELDS = ['set_cost_price', 'cost_price'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event' => $this->event,
            'description' => $this->description,
            'at' => $this->created_at?->toIso8601String(),
            'causer' => $this->causer instanceof User ? ['id' => $this->causer->id, 'name' => $this->causer->name] : null,
            // The administrator who did it while logged in as the causer.
            'impersonated_by' => $this->properties?->get('impersonated_by'),
            'subject' => $this->subjectSummary(),
            // Context for events without attribute changes (an area merge says what moved).
            'properties' => (object) ($this->properties?->only(['from', 'customers', 'suppliers', 'note'])->all() ?? []),
            'changes' => self::visibleChanges($this->resource, self::canSeeCost($request->user())),
        ];
    }

    /**
     * Whether an entry only changed things the viewer may not see (cost prices).
     */
    public static function isHiddenFrom(Activity $activity, ?User $viewer): bool
    {
        if ($activity->event !== 'updated' || self::canSeeCost($viewer)) {
            return false;
        }

        return self::visibleChanges($activity, true) !== [] && self::visibleChanges($activity, false) === [];
    }

    /**
     * @return list<array{field: string, piece: string|null, old: mixed, new: mixed}>
     */
    private static function visibleChanges(Activity $activity, bool $canSeeCost): array
    {
        if ($activity->event === 'created') {
            return [];
        }

        $changes = $activity->attribute_changes ?? new Collection;
        $new = collect(Arr::wrap($changes->get('attributes')));
        $old = collect(Arr::wrap($changes->get('old')));
        $list = [];

        foreach ($new->keys()->merge($old->keys())->unique() as $field) {
            if ($field === 'pieces') {
                array_push($list, ...self::pieceChanges(Arr::wrap($old->get('pieces')), Arr::wrap($new->get('pieces')), $canSeeCost));

                continue;
            }

            if ($field === 'lines') {
                array_push($list, ...self::lineChanges(Arr::wrap($old->get('lines')), Arr::wrap($new->get('lines'))));

                continue;
            }

            if (! $canSeeCost && in_array($field, self::COST_FIELDS, true)) {
                continue;
            }

            $list[] = [
                'field' => (string) $field,
                'piece' => null,
                'old' => self::present((string) $field, $old->get($field)),
                'new' => self::present((string) $field, $new->get($field)),
            ];
        }

        return $list;
    }

    /**
     * Piece-level changes recorded by SaveFurnitureModel: added, removed, or
     * changed fields of each piece.
     *
     * @param  array<int|string, mixed>  $before
     * @param  array<int|string, mixed>  $after
     * @return list<array{field: string, piece: string|null, old: mixed, new: mixed}>
     */
    private static function pieceChanges(array $before, array $after, bool $canSeeCost): array
    {
        $list = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $id) {
            $old = is_array($before[$id] ?? null) ? $before[$id] : null;
            $new = is_array($after[$id] ?? null) ? $after[$id] : null;

            if ($old === null && $new !== null) {
                $list[] = ['field' => 'piece_added', 'piece' => (string) $new['name'], 'old' => null, 'new' => $new['retail_price'] ?? null];

                continue;
            }

            if ($new === null && $old !== null) {
                $list[] = ['field' => 'piece_removed', 'piece' => (string) $old['name'], 'old' => null, 'new' => null];

                continue;
            }

            foreach (SaveFurnitureModel::pieceFields() as $field) {
                if (! $canSeeCost && in_array($field, self::COST_FIELDS, true)) {
                    continue;
                }

                if (($old[$field] ?? null) !== ($new[$field] ?? null)) {
                    $list[] = ['field' => 'piece_'.$field, 'piece' => (string) $new['name'], 'old' => $old[$field] ?? null, 'new' => $new[$field] ?? null];
                }
            }
        }

        return $list;
    }

    /**
     * Line-level changes recorded by SavePreform: added, removed, or changed
     * fields of each line (`piece` holds the line's name).
     *
     * @param  array<int|string, mixed>  $before
     * @param  array<int|string, mixed>  $after
     * @return list<array{field: string, piece: string|null, old: mixed, new: mixed}>
     */
    private static function lineChanges(array $before, array $after): array
    {
        $list = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $id) {
            $old = is_array($before[$id] ?? null) ? $before[$id] : null;
            $new = is_array($after[$id] ?? null) ? $after[$id] : null;

            if ($old === null && $new !== null) {
                $list[] = ['field' => 'line_added', 'piece' => (string) $new['name'], 'old' => null, 'new' => $new['line_total'] ?? null];

                continue;
            }

            if ($new === null && $old !== null) {
                $list[] = ['field' => 'line_removed', 'piece' => (string) $old['name'], 'old' => null, 'new' => null];

                continue;
            }

            foreach (['name', 'sale_unit', 'pieces', 'quantity', 'unit_price', 'color', 'notes', 'line_total'] as $field) {
                if (($old[$field] ?? null) !== ($new[$field] ?? null)) {
                    $list[] = ['field' => 'line_'.$field, 'piece' => (string) $new['name'], 'old' => $old[$field] ?? null, 'new' => $new[$field] ?? null];
                }
            }
        }

        return $list;
    }

    private static function canSeeCost(?User $viewer): bool
    {
        return (bool) $viewer?->can(PermissionName::ModelsViewCost->value);
    }

    /**
     * @return array{type: string, id: int|string|null, label: string}|null
     */
    private function subjectSummary(): ?array
    {
        $subject = $this->subject;

        if (! $subject instanceof Model) {
            // A deleted area is gone for good; its name is in the entry.
            $areaName = $this->resource->subject_type === (new Area)->getMorphClass()
                ? ($this->resource->attribute_changes?->get('old')['name'] ?? null)
                : null;

            return $areaName === null ? null : ['type' => 'area', 'id' => null, 'label' => $areaName];
        }

        $type = match (true) {
            $subject instanceof Customer => 'customer',
            $subject instanceof Supplier => 'supplier',
            $subject instanceof User => 'user',
            $subject instanceof Role => 'role',
            $subject instanceof Area => 'area',
            $subject instanceof FurnitureModel => 'model',
            $subject instanceof ShowroomDisplayItem => 'display_item',
            $subject instanceof Preform => 'preform',
            $subject instanceof ProductionOrder => 'production_order',
            $subject instanceof Payment => 'payment',
            $subject instanceof SupplierOrder => 'supplier_order',
            $subject instanceof SupplierPayment => 'supplier_payment',
            $subject instanceof StockItem => 'stock_item',
            $subject instanceof MaintenanceRequest => 'maintenance',
            $subject instanceof WeeklyPlan => 'weekly_plan',
            default => 'record',
        };

        $label = match (true) {
            $subject instanceof ShowroomDisplayItem => $subject->furnitureModel->name,
            $subject instanceof Preform => $subject->displayNumber(),
            $subject instanceof ProductionOrder => $subject->model_name,
            $subject instanceof Payment, $subject instanceof SupplierPayment => $subject->amount,
            $subject instanceof SupplierOrder => $subject->displayNumber(),
            $subject instanceof StockItem => $subject->name,
            $subject instanceof MaintenanceRequest => $subject->customer->name,
            $subject instanceof WeeklyPlan => $subject->week_start->format('d/m/Y'),
            default => (string) $subject->getAttribute('name'),
        };

        return ['type' => $type, 'id' => $subject->getKey(), 'label' => $label];
    }

    /**
     * A value ready for display (the frontend translates enum keys, booleans and money).
     */
    private static function present(string $field, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (in_array($field, self::PHONE_FIELDS, true) && is_string($value)) {
            return Phone::format($value);
        }

        if ($field === 'area_id' && is_numeric($value)) {
            return Area::query()->whereKey((int) $value)->value('name') ?? '#'.$value;
        }

        if ($field === 'furniture_model_id' && is_numeric($value)) {
            return FurnitureModel::withTrashed()->whereKey((int) $value)->value('name') ?? '#'.$value;
        }

        if ($field === 'customer_id' && is_numeric($value)) {
            return Customer::withTrashed()->whereKey((int) $value)->value('name') ?? '#'.$value;
        }

        if ($field === 'supplier_id' && is_numeric($value)) {
            return Supplier::withTrashed()->whereKey((int) $value)->value('name') ?? '#'.$value;
        }

        if ($field === 'preform_id' && is_numeric($value)) {
            return '#'.(Preform::withTrashed()->whereKey((int) $value)->value('number') ?? $value);
        }

        if ($field === 'sold_customer_id' && is_numeric($value)) {
            return Customer::withTrashed()->whereKey((int) $value)->value('name') ?? '#'.$value;
        }

        if ($field === 'sold_preform_id' && is_numeric($value)) {
            return '#'.(Preform::withTrashed()->whereKey((int) $value)->value('number') ?? $value);
        }

        if ($field === 'stock_item_id' && is_numeric($value)) {
            return StockItem::withTrashed()->whereKey((int) $value)->value('name') ?? '#'.$value;
        }

        if ($field === 'showroom_display_item_id' && is_numeric($value)) {
            return ShowroomDisplayItem::withTrashed()->with('furnitureModel')->find((int) $value)?->furnitureModel->name ?? '#'.$value;
        }

        if ($field === 'seller_id' && is_numeric($value)) {
            return User::withTrashed()->whereKey((int) $value)->value('name') ?? '#'.$value;
        }

        return $value;
    }
}
