<?php

namespace App\Models;

use App\Concerns\HasImages;
use App\Enums\MaintenanceStatus;
use Database\Factories\MaintenanceRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;

/**
 * An after-sales request (طلب صيانة): a customer, optionally the original
 * preform, what is wrong and when the team goes. Repairs are free, so there is
 * no money anywhere on it. Handled by is free text (the team aren't users).
 *
 * @property int $id
 * @property int $customer_id
 * @property int|null $preform_id
 * @property Carbon $requested_on
 * @property Carbon|null $visit_on
 * @property string $details
 * @property string|null $handled_by
 * @property MaintenanceStatus $status
 * @property Carbon|null $completed_on
 * @property string|null $resolution_note
 * @property string|null $cancel_reason
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Customer $customer
 * @property-read Preform|null $preform
 * @property-read User|null $creator
 */
#[Fillable(['customer_id', 'preform_id', 'requested_on', 'visit_on', 'details', 'handled_by'])]
class MaintenanceRequest extends Model implements HasMedia
{
    /** @use HasFactory<MaintenanceRequestFactory> */
    use HasFactory, HasImages, LogsActivity, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'open',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MaintenanceStatus::class,
            'requested_on' => 'date:Y-m-d',
            'visit_on' => 'date:Y-m-d',
            'completed_on' => 'date:Y-m-d',
        ];
    }

    /**
     * Status changes are logged by hand (with the date and the note).
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('maintenance')
            ->logOnly(['customer_id', 'preform_id', 'requested_on', 'visit_on', 'details', 'handled_by'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Preform, $this>
     */
    public function preform(): BelongsTo
    {
        return $this->belongsTo(Preform::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Requests that still need a visit: open or scheduled. The dashboard
     * count and the list's default filter both come from here.
     *
     * @param  Builder<MaintenanceRequest>  $query
     */
    public function scopeUnfinished(Builder $query): void
    {
        $query->whereIn('maintenance_requests.status', MaintenanceStatus::unfinished());
    }

    /**
     * Open and scheduled requests can be changed; finished ones are reopened first.
     */
    public function isEditable(): bool
    {
        return ! $this->trashed() && in_array($this->status, MaintenanceStatus::unfinished(), true);
    }

    /**
     * Nothing depends on a maintenance request.
     */
    public function hasLinkedData(): bool
    {
        return false;
    }
}
