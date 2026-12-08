<?php

namespace App\Models;

use Database\Factories\CashBoxClosingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * The day's count of the drawer. One per day; the expected cash and the Whish
 * balance are snapshots taken when the day was closed. Only an administrator
 * reopens (deletes) one, and that is logged.
 *
 * @property int $id
 * @property Carbon $closing_date
 * @property string $counted_cash
 * @property string $expected_cash
 * @property string $difference
 * @property string $whish_balance
 * @property string|null $note
 * @property int|null $closed_by
 * @property Carbon|null $created_at
 * @property-read User|null $closer
 */
#[Fillable(['closing_date', 'counted_cash', 'expected_cash', 'difference', 'whish_balance', 'note', 'closed_by'])]
class CashBoxClosing extends Model
{
    /** @use HasFactory<CashBoxClosingFactory> */
    use HasFactory, LogsActivity;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'closing_date' => 'date:Y-m-d',
            'counted_cash' => 'decimal:2',
            'expected_cash' => 'decimal:2',
            'difference' => 'decimal:2',
            'whish_balance' => 'decimal:2',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('cash_box')
            ->logOnly(['closing_date', 'counted_cash', 'expected_cash', 'difference', 'whish_balance', 'note'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
