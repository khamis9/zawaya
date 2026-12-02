<?php

namespace App\Models;

use App\Concerns\SearchesByNameAndPhone;
use App\Enums\CustomerType;
use App\Support\SearchText;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property string $name
 * @property string $search_name
 * @property string $phone
 * @property string|null $phone_secondary
 * @property int $area_id
 * @property string|null $address
 * @property string|null $floor
 * @property CustomerType $type
 * @property string|null $company_name
 * @property string|null $notes
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Area $area
 * @property-read User|null $creator
 */
#[Fillable(['name', 'phone', 'phone_secondary', 'area_id', 'address', 'floor', 'type', 'company_name', 'notes'])]
#[Hidden(['search_name'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, LogsActivity, SearchesByNameAndPhone, SoftDeletes;

    /**
     * Bootstrap the model: keep the normalized search name in sync.
     */
    protected static function booted(): void
    {
        static::saving(function (Customer $customer): void {
            $customer->search_name = SearchText::normalize($customer->name.' '.$customer->company_name);
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CustomerType::class,
        ];
    }

    /**
     * Log every change to the business fields (who, when, old → new).
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('customers')
            ->logOnly(['name', 'phone', 'phone_secondary', 'area_id', 'address', 'floor', 'type', 'company_name', 'notes'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<Preform, $this>
     */
    public function preforms(): HasMany
    {
        return $this->hasMany(Preform::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Goods ordered from outside suppliers for this customer.
     *
     * @return HasMany<SupplierOrder, $this>
     */
    public function supplierOrders(): HasMany
    {
        return $this->hasMany(SupplierOrder::class);
    }

    /**
     * Showroom display items sold to this customer.
     *
     * @return HasMany<ShowroomDisplayItem, $this>
     */
    public function soldDisplayItems(): HasMany
    {
        return $this->hasMany(ShowroomDisplayItem::class, 'sold_customer_id');
    }

    /**
     * After-sales requests from this customer.
     *
     * @return HasMany<MaintenanceRequest, $this>
     */
    public function maintenanceRequests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class);
    }

    /**
     * Whether business records (preforms, payments…) point at this customer,
     * which rules out permanent deletion.
     */
    public function hasLinkedData(): bool
    {
        return $this->preforms()->withTrashed()->exists()
            || $this->payments()->exists()
            || $this->maintenanceRequests()->withTrashed()->exists()
            || $this->soldDisplayItems()->withTrashed()->exists()
            || $this->supplierOrders()->withTrashed()->exists()
            || StockItem::withTrashed()->where('customer_id', $this->id)->exists();
    }
}
