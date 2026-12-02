<?php

namespace App\Models;

use App\Enums\WarehouseState;
use App\Support\WarehouseStates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

/**
 * One row of the warehouse list: a production order or a supplier order that
 * belongs to a preform, with its warehouse state. Read-only, built on the fly
 * from both tables (`source()`), never stored.
 *
 * @property string $row_key
 * @property string $kind production or supplier
 * @property int $order_id
 * @property int $preform_id
 * @property WarehouseState $state
 * @property string|null $arrived_on
 * @property string|null $delivered_on
 * @property bool $preform_ready
 * @property int $warehouse_total
 * @property int $warehouse_complete
 * @property-read Preform $preform
 * @property-read ProductionOrder|SupplierOrder|null $order
 */
class WarehouseEntry extends Model
{
    public const string PRODUCTION = 'production';

    public const string SUPPLIER = 'supplier';

    protected $table = 'warehouse_entries';

    protected $primaryKey = 'row_key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'state' => WarehouseState::class,
            'preform_ready' => 'boolean',
            'warehouse_total' => 'integer',
            'warehouse_complete' => 'integer',
        ];
    }

    /**
     * Every order that counts for its preform's warehouse (the same orders as
     * WarehouseStates): sent, not cancelled production orders and not
     * cancelled supplier orders linked to a preform.
     *
     * @return Builder<static>
     */
    public static function source(bool $withSupplierOrders = true): Builder
    {
        $production = DB::table('production_orders')
            ->whereNotNull('sent_at')->whereNull('cancelled_at')->whereNull('deleted_at')
            ->selectRaw("'production' as kind, ('production-' || id::text) as row_key, id as order_id, preform_id, warehouse_state as state, warehouse_arrived_on as arrived_on, warehouse_delivered_on as delivered_on");

        $union = $production;

        if ($withSupplierOrders) {
            $supplier = DB::table('supplier_orders')
                ->whereNotNull('preform_id')->where('status', '<>', 'cancelled')->whereNull('deleted_at')
                ->selectRaw("'supplier' as kind, ('supplier-' || id::text) as row_key, id as order_id, preform_id, warehouse_state as state, (case when warehouse_state = 'delivered_directly' then null else received_on end) as arrived_on, warehouse_delivered_on as delivered_on");

            $union = $production->unionAll($supplier);
        }

        return static::query()
            ->fromSub($union, 'warehouse_entries')
            ->select('warehouse_entries.*')
            ->addSelect([
                new Expression('(select '.WarehouseStates::TOTAL.' from preforms where preforms.id = warehouse_entries.preform_id) as warehouse_total'),
                new Expression('(select '.WarehouseStates::COMPLETE.' from preforms where preforms.id = warehouse_entries.preform_id) as warehouse_complete'),
                new Expression('exists (select 1 from preforms where preforms.id = warehouse_entries.preform_id and '.WarehouseStates::TOTAL.' > 0 and '.WarehouseStates::TOTAL.' = '.WarehouseStates::COMPLETE.') as preform_ready'),
            ]);
    }

    /**
     * @return BelongsTo<Preform, $this>
     */
    public function preform(): BelongsTo
    {
        return $this->belongsTo(Preform::class)->withTrashed();
    }

    /**
     * Put the real orders on the rows (`order` relation), two queries for any
     * number of rows.
     *
     * @param  Collection<int, WarehouseEntry>|iterable<WarehouseEntry>  $entries
     */
    public static function loadOrders(iterable $entries): void
    {
        $entries = collect($entries);

        $production = ProductionOrder::query()
            ->whereIn('id', $entries->where('kind', self::PRODUCTION)->pluck('order_id'))
            ->with(['warehouseArrivedBy', 'warehouseDeliveredBy'])
            ->get()->keyBy('id');

        $supplier = SupplierOrder::query()
            ->whereIn('id', $entries->where('kind', self::SUPPLIER)->pluck('order_id'))
            ->with(['supplier', 'lines', 'receiver', 'warehouseDeliveredBy'])
            ->get()->keyBy('id');

        foreach ($entries as $entry) {
            $entry->setRelation('order', $entry->kind === self::PRODUCTION ? $production->get($entry->order_id) : $supplier->get($entry->order_id));
        }
    }
}
