<?php

namespace App\Models;

use App\Concerns\HasPhoto;
use App\Enums\StockStatus;
use Database\Factories\StockItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;

/**
 * Finished goods kept in the warehouse that belong to no customer (مخزون
 * جاهز): a catalogue model or a free-text item, a quantity, a colour and a
 * place. It can have its own photo; the model's photo is shown otherwise.
 *
 * @property int $id
 * @property int|null $furniture_model_id
 * @property string $name
 * @property int $quantity
 * @property string|null $contents
 * @property string|null $color
 * @property Carbon $stocked_on
 * @property string|null $location
 * @property string|null $notes
 * @property StockStatus $status
 * @property Carbon|null $status_changed_on
 * @property int|null $sold_preform_id
 * @property string|null $status_note
 * @property int|null $showroom_display_item_id
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read FurnitureModel|null $furnitureModel
 * @property-read Preform|null $soldPreform
 * @property-read User|null $creator
 * @property-read ShowroomDisplayItem|null $showroomDisplayItem
 */
#[Fillable(['furniture_model_id', 'name', 'quantity', 'contents', 'color', 'stocked_on', 'location', 'notes'])]
class StockItem extends Model implements HasMedia
{
    /** @use HasFactory<StockItemFactory> */
    use HasFactory, HasPhoto, LogsActivity, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'in_stock',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'status' => StockStatus::class,
            'stocked_on' => 'date:Y-m-d',
            'status_changed_on' => 'date:Y-m-d',
        ];
    }

    /**
     * Status changes (and the preform a sale is linked to) are logged by hand.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('stock')
            ->logOnly(['furniture_model_id', 'name', 'quantity', 'contents', 'color', 'stocked_on', 'location', 'notes'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<FurnitureModel, $this>
     */
    public function furnitureModel(): BelongsTo
    {
        return $this->belongsTo(FurnitureModel::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Preform, $this>
     */
    public function soldPreform(): BelongsTo
    {
        return $this->belongsTo(Preform::class, 'sold_preform_id')->withTrashed();
    }

    /**
     * The showroom display item this stock came from, when it moved to the
     * warehouse from the floor.
     *
     * @return BelongsTo<ShowroomDisplayItem, $this>
     */
    public function showroomDisplayItem(): BelongsTo
    {
        return $this->belongsTo(ShowroomDisplayItem::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Nothing depends on a stock item.
     */
    public function hasLinkedData(): bool
    {
        return false;
    }
}
