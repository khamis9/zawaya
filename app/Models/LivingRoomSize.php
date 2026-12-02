<?php

namespace App\Models;

use App\Support\CatalogLists;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * The size of a living-room piece (large, corner, chairs…), a list the client
 * manages. Production orders count quantities per size; a size with a side
 * (a corner) is made left or right.
 *
 * @property int $id
 * @property string $key
 * @property string $name_ar
 * @property string|null $name_en
 * @property bool $has_side
 * @property int $sort_order
 * @property Carbon|null $archived_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['key', 'name_ar', 'name_en', 'has_side', 'sort_order', 'archived_at'])]
class LivingRoomSize extends Model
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
            'has_side' => 'boolean',
            'sort_order' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('catalog')
            ->logOnly(['name_ar', 'name_en', 'has_side', 'archived_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @param  Builder<LivingRoomSize>  $query
     * @return Builder<LivingRoomSize>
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
     * Whether any piece or order row holds this size.
     */
    public function isInUse(): bool
    {
        return DB::table('furniture_model_pieces')->where('size_type', $this->key)->exists()
            || DB::table('preform_line_pieces')->where('size_type', $this->key)->exists()
            || DB::table('production_order_items')->where('size_type', $this->key)->exists();
    }
}
