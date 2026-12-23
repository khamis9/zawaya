<?php

namespace App\Http\Resources;

use App\Actions\Catalog\SaveFurnitureModel;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Area;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\FurnitureModel;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Preform;
use App\Models\ProductionOrder;
use App\Models\ShowroomDisplayItem;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\SupplierItem;
use App\Models\SupplierOrder;
use App\Models\SupplierPayment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Support\ActivityHistory;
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
 * Cost prices are left out for viewers without `models.view_cost`, catalog
 * retail and wholesale prices for viewers without `models.view`.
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

    /** What a preform costs the business: only for people who see profits. */
    private const array PROFIT_FIELDS = ['cost_total', 'line_cost'];

    /**
     * Catalog prices, only shown to users who may see models.
     *
     * @var list<string>
     */
    /** Customer account matters: only for people who see the accounts. */
    private const array ACCOUNT_FIELDS = ['next_payment_on'];

    private const array PAY_FIELDS = ['salary'];

    /** Fields that hold an amount or a price (see changesMoney()). */
    private const string MONEY_FIELD_PATTERN = '/price|total|amount|paid|remaining|held|subtotal|discount|first_payment|cost|_added$/';

    private const array PRICE_FIELDS = ['set_retail_price', 'set_wholesale_price', 'retail_price', 'wholesale_price', 'sale_price'];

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
            // Context for events without attribute changes (an area merge or a
            // preform's change of customer says what moved).
            'properties' => (object) ($this->properties?->only(['from', 'to', 'preform', 'customers', 'suppliers', 'note'])->all() ?? []),
            'changes' => self::visibleChanges($this->resource, self::hiddenFields($request->user())),
        ];
    }

    /**
     * Whether an entry changed an amount or a price (a line or piece price, a
     * total, a payment, a discount). The factory's view gets none of those.
     */
    public static function changesMoney(Activity $activity): bool
    {
        return collect(self::visibleChanges($activity, []))
            ->contains(fn (array $change): bool => preg_match(self::MONEY_FIELD_PATTERN, $change['field']) === 1);
    }

    /**
     * Whether the viewer gets nothing of an entry: it is about a payment that
     * belongs to customer accounts, or it only changed prices they may not see.
     */
    public static function isHiddenFrom(Activity $activity, ?User $viewer): bool
    {
        if ($activity->subject_type === (new Payment)->getMorphClass() && ! $viewer?->seesCustomerAccounts()) {
            $payment = $activity->subject;

            return ! $payment instanceof Payment || ! $payment->isShownWithoutAccounts();
        }

        if ($activity->log_name === ActivityHistory::PROFITS_LOG && ! $viewer?->can(PermissionName::ProfitsView->value)) {
            return true;
        }

        $hidden = self::hiddenFields($viewer);

        if ($activity->event !== 'updated' || $hidden === []) {
            return false;
        }

        return self::visibleChanges($activity, []) !== [] && self::visibleChanges($activity, $hidden) === [];
    }

    /**
     * @param  list<string>  $hidden  fields the viewer may not see
     * @return list<array{field: string, piece: string|null, old: mixed, new: mixed}>
     */
    private static function visibleChanges(Activity $activity, array $hidden): array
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
                array_push($list, ...self::pieceChanges(Arr::wrap($old->get('pieces')), Arr::wrap($new->get('pieces')), $hidden));

                continue;
            }

            if ($field === 'lines') {
                array_push($list, ...self::lineChanges(Arr::wrap($old->get('lines')), Arr::wrap($new->get('lines'))));

                continue;
            }

            if (in_array($field, $hidden, true)) {
                continue;
            }

            $list[] = [
                'field' => (string) $field,
                // A line's cost change says which line.
                'piece' => $field === 'line_cost' ? $activity->properties?->get('line') : null,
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
     * @param  list<string>  $hidden
     * @return list<array{field: string, piece: string|null, old: mixed, new: mixed}>
     */
    private static function pieceChanges(array $before, array $after, array $hidden): array
    {
        $list = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $id) {
            $old = is_array($before[$id] ?? null) ? $before[$id] : null;
            $new = is_array($after[$id] ?? null) ? $after[$id] : null;

            if ($old === null && $new !== null) {
                $price = in_array('retail_price', $hidden, true) ? null : ($new['retail_price'] ?? null);
                $list[] = ['field' => 'piece_added', 'piece' => (string) $new['name'], 'old' => null, 'new' => $price];

                continue;
            }

            if ($new === null && $old !== null) {
                $list[] = ['field' => 'piece_removed', 'piece' => (string) $old['name'], 'old' => null, 'new' => null];

                continue;
            }

            foreach (SaveFurnitureModel::pieceFields() as $field) {
                if (in_array($field, $hidden, true)) {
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

            foreach (['name', 'category', 'sale_unit', 'source', 'pieces', 'quantity', 'unit_price', 'color', 'details', 'notes', 'remarks', 'line_total', 'images'] as $field) {
                if (($old[$field] ?? null) !== ($new[$field] ?? null)) {
                    $list[] = ['field' => 'line_'.$field, 'piece' => (string) $new['name'], 'old' => $old[$field] ?? null, 'new' => $new[$field] ?? null];
                }
            }
        }

        return $list;
    }

    /**
     * @return list<string>
     */
    private static function hiddenFields(?User $viewer): array
    {
        return [
            ...($viewer?->can(PermissionName::ModelsViewCost->value) ? [] : self::COST_FIELDS),
            ...($viewer?->can(PermissionName::ProfitsView->value) ? [] : self::PROFIT_FIELDS),
            ...($viewer !== null && SupplierItem::seesBuyPrice($viewer) ? [] : ['buy_price']),
            ...($viewer?->can(PermissionName::ModelsView->value) ? [] : self::PRICE_FIELDS),
            ...($viewer?->can(PermissionName::EmployeesManage->value) ? [] : self::PAY_FIELDS),
            // A display price is money: never for the factory role.
            ...($viewer?->hasRole(RoleName::Factory->value) ? ['price'] : []),
            ...($viewer?->seesCustomerAccounts() ? [] : self::ACCOUNT_FIELDS),
        ];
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
            $subject instanceof Employee => 'employee',
            $subject instanceof SupplierItem => 'supplier_item',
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
            $subject instanceof SystemSetting => 'settings',
            default => 'record',
        };

        $label = match (true) {
            $subject instanceof ShowroomDisplayItem => $subject->displayName(),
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

        // The business phone numbers (system settings).
        if ($field === 'phones' && is_array($value)) {
            return $value === [] ? null : implode(' · ', array_map(fn (mixed $phone): string => (string) Phone::format((string) $phone), $value));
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
            return ShowroomDisplayItem::withTrashed()->with(['furnitureModel', 'supplierItem'])->find((int) $value)?->displayName() ?: '#'.$value;
        }

        if ($field === 'supplier_item_id' && is_numeric($value)) {
            return SupplierItem::query()->whereKey((int) $value)->value('name') ?? '#'.$value;
        }

        if ($field === 'seller_id' && is_numeric($value)) {
            return User::withTrashed()->whereKey((int) $value)->value('name') ?? '#'.$value;
        }

        return $value;
    }
}
