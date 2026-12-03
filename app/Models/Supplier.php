<?php

namespace App\Models;

use App\Concerns\SearchesByNameAndPhone;
use App\Support\SearchText;
use Database\Factories\SupplierFactory;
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
 * @property string|null $contact_person
 * @property string $phone
 * @property string|null $phone_secondary
 * @property int|null $area_id
 * @property string|null $address
 * @property list<string> $categories
 * @property string|null $categories_note
 * @property string|null $notes
 * @property bool $is_active
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Area|null $area
 * @property-read User|null $creator
 */
#[Fillable(['name', 'contact_person', 'phone', 'phone_secondary', 'area_id', 'address', 'categories', 'categories_note', 'notes', 'is_active'])]
#[Hidden(['search_name'])]
class Supplier extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use HasFactory, LogsActivity, SearchesByNameAndPhone, SoftDeletes;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'categories' => '[]',
        'is_active' => true,
    ];

    /**
     * Bootstrap the model: keep the normalized search name (name + contact) in sync.
     */
    protected static function booted(): void
    {
        static::saving(function (Supplier $supplier): void {
            $supplier->search_name = SearchText::normalize($supplier->name.' '.$supplier->contact_person);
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
            'categories' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Log every change to the business fields (who, when, old → new).
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('suppliers')
            ->logOnly(['name', 'contact_person', 'phone', 'phone_secondary', 'area_id', 'address', 'categories', 'categories_note', 'notes', 'is_active'])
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
     * @return HasMany<SupplierOrder, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(SupplierOrder::class);
    }

    /**
     * @return HasMany<SupplierItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SupplierItem::class);
    }

    /**
     * @return HasMany<SupplierPayment, $this>
     */
    public function supplierPayments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    /**
     * Whether business records (orders, payments, items) point at this supplier, which
     * rules out permanent deletion.
     */
    public function hasLinkedData(): bool
    {
        return $this->orders()->withTrashed()->exists() || $this->supplierPayments()->exists() || $this->items()->exists();
    }

    /**
     * Whether the supplier can receive new orders and payments (not archived).
     */
    public function acceptsOrders(): bool
    {
        return ! $this->trashed() && $this->is_active;
    }
}
