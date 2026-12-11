<?php

namespace App\Models;

use App\Concerns\HasImages;
use App\Enums\PermissionName;
use App\Support\SearchText;
use Database\Factories\SupplierItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;

/**
 * One thing a supplier sells us (the supplier's catalog): name, category
 * (a CatalogLists key), description, photos and the buy, wholesale and retail
 * prices, all optional. Archived items are not offered for new orders.
 *
 * @property int $id
 * @property int $supplier_id
 * @property string $name
 * @property string $search_name
 * @property string|null $category
 * @property string|null $description
 * @property string|null $buy_price
 * @property string|null $wholesale_price
 * @property string|null $retail_price
 * @property Carbon|null $archived_at
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Supplier $supplier
 * @property-read User|null $creator
 * @property-read Collection<int, SupplierOrderLine> $orderLines
 * @property-read Collection<int, ShowroomDisplayItem> $displayItems
 */
#[Fillable(['supplier_id', 'name', 'category', 'description', 'buy_price', 'wholesale_price', 'retail_price'])]
class SupplierItem extends Model implements HasMedia
{
    /** @use HasFactory<SupplierItemFactory> */
    use HasFactory, HasImages, LogsActivity;

    protected static function booted(): void
    {
        static::saving(function (SupplierItem $item): void {
            $item->search_name = SearchText::normalize($item->name);
        });
    }

    /**
     * The buy price is seen with catalog costs, or by whoever sees supplier
     * orders (they read it on every order anyway).
     */
    public static function seesBuyPrice(User $user): bool
    {
        return $user->can(PermissionName::ModelsViewCost->value) || $user->can(PermissionName::SupplierOrdersView->value);
    }

    /**
     * Wholesale and retail prices follow catalog prices.
     */
    public static function seesSalePrices(User $user): bool
    {
        return $user->can(PermissionName::ModelsView->value);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'buy_price' => 'decimal:2',
            'wholesale_price' => 'decimal:2',
            'retail_price' => 'decimal:2',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * `archived_at` is logged by hand as an event.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('supplier_items')
            ->logOnly(['supplier_id', 'name', 'category', 'description', 'buy_price', 'wholesale_price', 'retail_price'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /**
     * @return HasMany<SupplierOrderLine, $this>
     */
    public function orderLines(): HasMany
    {
        return $this->hasMany(SupplierOrderLine::class);
    }

    /**
     * Showroom display items made from this item.
     *
     * @return HasMany<ShowroomDisplayItem, $this>
     */
    public function displayItems(): HasMany
    {
        return $this->hasMany(ShowroomDisplayItem::class);
    }

    /**
     * @param  Builder<SupplierItem>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('supplier_items.archived_at');
    }

    /**
     * Every word of the term, in any order, in the item's or the supplier's name.
     *
     * @param  Builder<SupplierItem>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        foreach (SearchText::words($term) as $word) {
            $like = '%'.SearchText::escapeLike(SearchText::normalize($word)).'%';

            $query->where(fn (Builder $item) => $item
                ->where('supplier_items.search_name', 'like', $like)
                ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->where('search_name', 'like', $like)));
        }
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Whether an order line or a showroom display item was made from it: then it can only be archived.
     */
    public function hasLinkedData(): bool
    {
        return $this->orderLines()->exists() || $this->displayItems()->exists();
    }
}
