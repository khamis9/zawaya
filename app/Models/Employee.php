<?php

namespace App\Models;

use App\Concerns\HasImages;
use App\Concerns\SearchesByNameAndPhone;
use App\Enums\MaritalStatus;
use App\Support\SearchText;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;

/**
 * A person who works for the business. The ID photo (front and back) lives in
 * the `images` collection, at most two.
 *
 * @property int $id
 * @property string $full_name
 * @property string $search_name
 * @property string|null $father_name
 * @property string|null $mother_name
 * @property string $phone
 * @property string|null $phone_secondary
 * @property string|null $address
 * @property MaritalStatus|null $marital_status
 * @property string|null $salary
 * @property string|null $previous_workplace
 * @property string|null $notes
 * @property bool $is_active
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read User|null $creator
 */
#[Fillable(['full_name', 'father_name', 'mother_name', 'phone', 'phone_secondary', 'address', 'marital_status', 'salary', 'previous_workplace', 'notes', 'is_active'])]
#[Hidden(['search_name'])]
class Employee extends Model implements HasMedia
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory, HasImages, LogsActivity, SearchesByNameAndPhone, SoftDeletes;

    /** Photos of the ID card (front and back). */
    public const int MAX_PHOTOS = 2;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    protected static function booted(): void
    {
        static::saving(function (Employee $employee): void {
            $employee->search_name = SearchText::normalize($employee->full_name);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'marital_status' => MaritalStatus::class,
            'salary' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('employees')
            ->logOnly(['full_name', 'father_name', 'mother_name', 'phone', 'phone_secondary', 'address', 'marital_status', 'salary', 'previous_workplace', 'notes', 'is_active'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
