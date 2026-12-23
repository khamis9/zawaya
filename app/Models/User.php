<?php

namespace App\Models;

use App\Enums\Locale;
use App\Enums\NotificationType;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\TwoFactorAuthenticatable;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property Locale $locale
 * @property bool $is_active
 * @property Carbon|null $last_login_at
 * @property array<string, bool>|null $notification_preferences
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property Carbon|null $password_changed_at
 * @property int|null $password_changed_by
 * @property-read User|null $passwordChangedBy
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name', 'email', 'phone', 'locale', 'is_active', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, HasRoles, LogsActivity, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'locale' => 'en',
        'is_active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'locale' => Locale::class,
            'is_active' => 'boolean',
            'password' => 'hashed',
            'password_changed_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'notification_preferences' => 'array',
        ];
    }

    /**
     * Log profile and status changes. Passwords, tokens and logins are never logged;
     * role and password-reset events are logged explicitly by the admin actions.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('users')
            ->logOnly(['name', 'email', 'phone', 'locale', 'is_active'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * Set a new password and remember when and by whom (null for the system).
     * Every real change goes through here; the caller saves. A hash upgrade at
     * sign-in is not a change, which is why this isn't a model hook.
     */
    public function setPassword(#[\SensitiveParameter] string $password, ?User $changedBy): static
    {
        return $this->forceFill([
            'password' => $password,
            'password_changed_at' => now(),
            'password_changed_by' => $changedBy?->id,
        ]);
    }

    /**
     * Who last set the password (archived accounts included).
     *
     * @return BelongsTo<User, $this>
     */
    public function passwordChangedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'password_changed_by')->withTrashed();
    }

    /**
     * Get the user's preferred locale for notifications and mail.
     */
    public function preferredLocale(): string
    {
        return $this->locale->value;
    }

    /**
     * Whether this type should also reach the user's devices by push. Every
     * type is on until the user mutes it; the bell always keeps the entry.
     */
    public function wantsPush(NotificationType $type): bool
    {
        return $type === NotificationType::Test || ($this->notification_preferences[$type->value] ?? true);
    }

    /**
     * The user's single role (Zawaya gives each user exactly one).
     */
    public function primaryRole(): ?RoleName
    {
        $role = $this->roles->first();

        return $role instanceof Role ? RoleName::tryFrom($role->name) : null;
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(RoleName::Admin);
    }

    /**
     * Every column that names a user. A test compares this list with the
     * database's foreign keys, so a new one can't be forgotten.
     *
     * @var array<string, list<string>>
     */
    public const array LINKED_COLUMNS = [
        'customers' => ['created_by'],
        'suppliers' => ['created_by'],
        'employees' => ['created_by'],
        'furniture_models' => ['created_by'],
        'showroom_display_items' => ['created_by'],
        'preforms' => ['seller_id', 'created_by', 'cancelled_by', 'warehouse_received_by'],
        'preform_lines' => ['cost_entered_by'],
        'payments' => ['received_by', 'voided_by'],
        'production_orders' => ['sent_by', 'created_by', 'warehouse_arrived_by', 'warehouse_delivered_by'],
        'supplier_orders' => ['created_by', 'cancelled_by', 'received_by', 'warehouse_delivered_by', 'sent_by'],
        'supplier_items' => ['created_by'],
        'supplier_payments' => ['paid_by', 'voided_by'],
        'stock_items' => ['created_by'],
        'maintenance_requests' => ['created_by'],
        'cash_box_entries' => ['created_by', 'voided_by'],
        'cash_box_closings' => ['closed_by'],
        'weekly_plans' => ['generated_by'],
        'users' => ['password_changed_by'],
    ];

    /**
     * Whether anything records what this user did, which rules out permanent
     * deletion (deactivate or archive the account instead): activity they
     * caused, or a record that names them. What others did to the account
     * itself (creating, editing or archiving it) doesn't count, otherwise no
     * account could ever be deleted. Signing in leaves no record either.
     */
    public function hasLinkedData(): bool
    {
        // An administrator working through "Log in as" always has their own
        // "impersonation started" entry, so causers cover that too.
        if (Activity::query()->causedBy($this)->exists()) {
            return true;
        }

        foreach (self::LINKED_COLUMNS as $table => $columns) {
            $linked = DB::table($table)
                ->where(function (QueryBuilder $query) use ($columns): void {
                    foreach ($columns as $column) {
                        $query->orWhere($column, $this->id);
                    }
                })
                // Setting one's own password links the account to itself only.
                ->when($table === 'users', fn (QueryBuilder $query) => $query->where('id', '!=', $this->id))
                ->exists();

            if ($linked) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether this user sees every payment of a preform, with receipt numbers.
     * Everyone else with `preforms.view` sees the first payment and the paid and
     * remaining totals.
     */
    public function seesCustomerAccounts(): bool
    {
        return $this->can(PermissionName::CustomerAccountsView->value);
    }

    /**
     * Whether this user only gets the factory's view of production orders:
     * sent orders, with no prices, preform pages or payments.
     */
    public function seesFactoryViewOnly(): bool
    {
        return $this->hasRole(RoleName::Factory) || ! $this->can(PermissionName::PreformsView->value);
    }

    /**
     * Whether this user may see catalog prices (retail, wholesale, sale and set
     * prices): `models.view`, never for the Factory role. `models.view` alone
     * opens the catalog pages; this decides about the money in them.
     */
    public function seesPrices(): bool
    {
        return $this->can(PermissionName::ModelsView->value) && ! $this->hasRole(RoleName::Factory);
    }

    /**
     * Active users who may write preforms, so who can be chosen as the seller.
     *
     * @param  Builder<User>  $query
     */
    public function scopeSellers(Builder $query): void
    {
        $query->where('users.is_active', true)->permission(PermissionName::PreformsCreate->value);
    }

    /**
     * Active (not deactivated, not archived) administrators.
     *
     * @param  Builder<User>  $query
     */
    public function scopeActiveAdmins(Builder $query): void
    {
        $query->where('is_active', true)->role(RoleName::Admin);
    }
}
