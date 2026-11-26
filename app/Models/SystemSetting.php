<?php

namespace App\Models;

use App\Enums\Locale;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * The system-wide settings of Administration › Settings: one row (id 1,
 * created by its migration), read with current().
 *
 * @property int $id
 * @property string|null $shop_name_ar
 * @property string|null $shop_name_en
 * @property list<string> $phones
 * @property string|null $address_ar
 * @property string|null $address_en
 * @property string|null $footer_note
 * @property Locale $default_print_language
 * @property int $default_delivery_lead_days
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['shop_name_ar', 'shop_name_en', 'phones', 'address_ar', 'address_en', 'footer_note', 'default_print_language', 'default_delivery_lead_days'])]
class SystemSetting extends Model
{
    use LogsActivity;

    public const int ID = 1;

    public const int MAX_PHONES = 3;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'phones' => '[]',
        'default_print_language' => 'ar',
        'default_delivery_lead_days' => 0,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'phones' => 'array',
            'default_print_language' => Locale::class,
            'default_delivery_lead_days' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('settings')
            ->logOnly(['shop_name_ar', 'shop_name_en', 'phones', 'address_ar', 'address_en', 'footer_note', 'default_print_language', 'default_delivery_lead_days'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * The settings as saved (the defaults, should the row be missing).
     */
    public static function current(): self
    {
        return static::query()->find(self::ID) ?? (new self)->forceFill(['id' => self::ID]);
    }

    /**
     * What a printed document shows of the business, in the given language. A
     * name or address missing in that language is taken from the other one.
     *
     * @return array{name: string|null, address: string|null, phones: list<string>, footer: string|null}
     */
    public function printDetails(Locale $locale): array
    {
        $arabic = $locale === Locale::Ar;

        return [
            'name' => $arabic ? ($this->shop_name_ar ?? $this->shop_name_en) : ($this->shop_name_en ?? $this->shop_name_ar),
            'address' => $arabic ? ($this->address_ar ?? $this->address_en) : ($this->address_en ?? $this->address_ar),
            'phones' => array_map(fn (string $phone): string => (string) Phone::format($phone), $this->phones),
            'footer' => $this->footer_note,
        ];
    }
}
