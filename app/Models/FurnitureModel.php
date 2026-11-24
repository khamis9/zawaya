<?php

namespace App\Models;

use App\Concerns\HasPhoto;
use App\Enums\CustomerType;
use App\Enums\ProductCategory;
use App\Support\Money;
use App\Support\SearchText;
use Closure;
use Database\Factories\FurnitureModelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;

/**
 * A furniture model in the catalog (الموديلات). It is sold as a full set
 * (when it has a set retail price), as individual pieces, or both.
 *
 * Wholesale prices are optional: wholesale customers fall back to the retail
 * price. Cost prices are only shown to users with `models.view_cost`.
 *
 * @property int $id
 * @property string $name
 * @property string $search_name
 * @property ProductCategory $category
 * @property string|null $description
 * @property string|null $set_retail_price
 * @property string|null $set_wholesale_price
 * @property string|null $set_cost_price
 * @property bool $is_active
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Collection<int, FurnitureModelPiece> $pieces
 * @property-read User|null $creator
 */
#[Fillable(['name', 'category', 'description', 'set_retail_price', 'set_wholesale_price', 'set_cost_price', 'is_active'])]
#[Hidden(['search_name'])]
class FurnitureModel extends Model implements HasMedia
{
    /** @use HasFactory<FurnitureModelFactory> */
    use HasFactory, HasPhoto, LogsActivity, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * Bootstrap the model: keep the normalized search name in sync.
     */
    protected static function booted(): void
    {
        static::saving(function (FurnitureModel $model): void {
            $model->search_name = SearchText::normalize($model->name);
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
            'category' => ProductCategory::class,
            'set_retail_price' => 'decimal:2',
            'set_wholesale_price' => 'decimal:2',
            'set_cost_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('models')
            ->logOnly(['name', 'category', 'description', 'set_retail_price', 'set_wholesale_price', 'set_cost_price', 'is_active'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return HasMany<FurnitureModelPiece, $this>
     */
    public function pieces(): HasMany
    {
        return $this->hasMany(FurnitureModelPiece::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<ShowroomDisplayItem, $this>
     */
    public function displayItems(): HasMany
    {
        return $this->hasMany(ShowroomDisplayItem::class);
    }

    /**
     * @return HasMany<StockItem, $this>
     */
    public function stockItems(): HasMany
    {
        return $this->hasMany(StockItem::class);
    }

    /**
     * @return HasMany<PreformLine, $this>
     */
    public function preformLines(): HasMany
    {
        return $this->hasMany(PreformLine::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        // Every word must appear, in any order.
        foreach (SearchText::words($term) as $word) {
            $query->where('search_name', 'like', '%'.SearchText::escapeLike($word).'%');
        }
    }

    /**
     * Whether the model is sold as a full set.
     */
    public function sellsSet(): bool
    {
        return $this->set_retail_price !== null;
    }

    /**
     * The full-set price for a customer type (wholesale falls back to retail).
     */
    public function setPriceFor(CustomerType $type): ?string
    {
        return $type === CustomerType::Wholesale
            ? ($this->set_wholesale_price ?? $this->set_retail_price)
            : $this->set_retail_price;
    }

    /**
     * The one retail price a model shows everywhere: the set retail price, or
     * the sum of all its pieces' retail prices when it has none. Never a
     * "from" price. Needs the pieces loaded.
     */
    public function retailPrice(): ?string
    {
        return $this->set_retail_price
            ?? $this->sumOfPieces(fn (FurnitureModelPiece $piece): ?string => $piece->retail_price);
    }

    /**
     * The same rule for wholesale: the set wholesale price, else the set
     * retail price, else the sum of the pieces' wholesale prices (a piece
     * without one counts at its retail price).
     */
    public function wholesalePrice(): ?string
    {
        return $this->set_wholesale_price
            ?? $this->set_retail_price
            ?? $this->sumOfPieces(fn (FurnitureModelPiece $piece): ?string => $piece->wholesale_price ?? $piece->retail_price);
    }

    /**
     * @param  Closure(FurnitureModelPiece): ?string  $price
     */
    private function sumOfPieces(Closure $price): ?string
    {
        $prices = $this->pieces->map($price)->filter(fn (?string $amount): bool => $amount !== null);

        return $prices->isEmpty() ? null : Money::fromCents($prices->sum(fn (string $amount): int => Money::toCents($amount)));
    }

    /**
     * Records that depend on this model and block a permanent delete.
     */
    public function hasLinkedData(): bool
    {
        return $this->displayItems()->withTrashed()->exists()
            || $this->stockItems()->withTrashed()->exists()
            || $this->preformLines()->exists();
    }
}
