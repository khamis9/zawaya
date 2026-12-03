<?php

namespace App\Models;

use App\Enums\ProductionOrderType;
use App\Support\CatalogLists;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * What Zawaya sells and what suppliers provide (صالونات, غرف نوم…), a list the
 * client manages. Records keep the `key`; the `layout` decides the shape of
 * the production orders made for the category.
 *
 * @property int $id
 * @property string $key
 * @property string $name_ar
 * @property string|null $name_en
 * @property ProductionOrderType $layout
 * @property int $sort_order
 * @property Carbon|null $archived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['key', 'name_ar', 'name_en', 'layout', 'sort_order', 'archived_at'])]
class ProductCategory extends Model
{
    use LogsActivity;

    /**
     * Deleting is logged by hand (the controller), like areas.
     *
     * @var list<string>
     */
    protected static $recordEvents = ['created', 'updated'];

    protected static function booted(): void
    {
        $forget = fn () => app(CatalogLists::class)->forget();

        static::saved($forget);
        static::deleted($forget);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'layout' => ProductionOrderType::class,
            'sort_order' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('catalog')
            ->logOnly(['name_ar', 'name_en', 'layout', 'archived_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @param  Builder<ProductCategory>  $query
     * @return Builder<ProductCategory>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    /**
     * The name in the current language; English falls back to the Arabic name.
     */
    public function name(): string
    {
        return $this->nameIn(app()->getLocale());
    }

    public function nameIn(string $locale): string
    {
        return $locale === 'ar' ? $this->name_ar : ($this->name_en ?: $this->name_ar);
    }

    /**
     * Whether any record holds this category (deleted ones included).
     */
    public function isInUse(): bool
    {
        return DB::table('furniture_models')->where('category', $this->key)->exists()
            || DB::table('preform_lines')->where('category', $this->key)->exists()
            || DB::table('supplier_items')->where('category', $this->key)->exists()
            || DB::table('suppliers')->whereRaw('categories @> ?::jsonb', [json_encode([$this->key])])->exists();
    }
}
