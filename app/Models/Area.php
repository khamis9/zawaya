<?php

namespace App\Models;

use App\Support\SearchText;
use Database\Factories\AreaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A place customers, suppliers, deliveries and maintenance visits are in (المنطقة).
 *
 * @property int $id
 * @property string $name
 * @property string $search_name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name'])]
class Area extends Model
{
    /** @use HasFactory<AreaFactory> */
    use HasFactory, LogsActivity;

    /**
     * Deleting is logged by hand (AreaController), so a merge stays one entry.
     *
     * @var list<string>
     */
    protected static $recordEvents = ['created', 'updated'];

    /**
     * Bootstrap the model: keep the normalized search name in sync.
     */
    protected static function booted(): void
    {
        static::saving(function (Area $area): void {
            $area->search_name = SearchText::normalize($area->name);
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('areas')
            ->logOnly(['name'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return HasMany<Customer, $this>
     */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /**
     * @return HasMany<Supplier, $this>
     */
    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class);
    }

    /**
     * Whether any record (including archived ones) still points at this area.
     */
    public function isInUse(): bool
    {
        return $this->customers()->withTrashed()->exists()
            || $this->suppliers()->withTrashed()->exists();
    }

    /**
     * Areas whose name contains the search term (case- and Arabic-variant-insensitive).
     *
     * @param  Builder<Area>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = SearchText::normalize($term);

        if ($term !== '') {
            $query->where('search_name', 'like', '%'.SearchText::escapeLike($term).'%');
        }
    }

    /**
     * Find an area by name regardless of case or Arabic letter variants.
     */
    public static function findByName(string $name): ?self
    {
        return static::query()->where('search_name', SearchText::normalize($name))->first();
    }
}
