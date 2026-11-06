<?php

namespace App\Http\Requests;

use App\Models\Area;
use App\Support\SearchText;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Rename an area. The new name may not match another area (ignoring case and Arabic letter variants).
 */
class UpdateAreaRequest extends StoreAreaRequest
{
    /**
     * @return array<string, ValidationRule|Closure|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120', function (string $attribute, mixed $value, Closure $fail): void {
                $area = $this->route('area');
                $taken = Area::query()
                    ->where('search_name', SearchText::normalize((string) $value))
                    ->when($area instanceof Area ? $area->id : null, fn ($query, int $areaId) => $query->whereKeyNot($areaId))
                    ->exists();

                if ($taken) {
                    $fail(__('areas.name_taken'));
                }
            }],
        ];
    }
}
