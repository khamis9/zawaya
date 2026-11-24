<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\WeeklyPlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A snapshot of one week (Monday to Sunday), generated on the Sunday night
 * before it. Read through `App\Support\WeeklyPlanView`, never sent raw.
 *
 * @property int $id
 * @property CarbonImmutable $week_start
 * @property CarbonImmutable $generated_at
 * @property int|null $generated_by
 * @property array<string, mixed> $data
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $generator
 */
#[Fillable(['week_start', 'generated_at', 'generated_by', 'data'])]
class WeeklyPlan extends Model
{
    /** @use HasFactory<WeeklyPlanFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'week_start' => 'immutable_date',
            'generated_at' => 'immutable_datetime',
            'data' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by')->withTrashed();
    }

    /**
     * The plan of the week that contains this date.
     */
    public static function forWeekOf(CarbonImmutable $date): ?self
    {
        return self::query()->whereDate('week_start', self::mondayOf($date))->first();
    }

    public static function mondayOf(CarbonImmutable $date): CarbonImmutable
    {
        return $date->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
    }

    /**
     * The Monday of a week given as an ISO date (`?week=2026-12-02`), or null
     * when the value isn't a real date.
     */
    public static function mondayFromQuery(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return ! $date instanceof CarbonImmutable || $date->toDateString() !== $value ? null : self::mondayOf($date);
    }
}
