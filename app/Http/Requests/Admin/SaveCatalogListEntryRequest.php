<?php

namespace App\Http\Requests\Admin;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;

/**
 * An entry of a managed list (a category or a living-room size): the Arabic
 * name is required, the English one is optional (English then shows the
 * Arabic name). Neither may match another entry's, ignoring case.
 */
abstract class SaveCatalogListEntryRequest extends FormRequest
{
    /**
     * The table of the list.
     */
    abstract protected function table(): string;

    /**
     * The entry being edited, when there is one.
     */
    abstract protected function entry(): ?Model;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|Closure|array<mixed>|string>
     */
    protected function nameRules(): array
    {
        return [
            'name_ar' => ['required', 'string', 'max:60', $this->unique('name_ar')],
            'name_en' => ['nullable', 'string', 'max:60', $this->unique('name_en')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name_ar' => __('fields.name_ar'),
            'name_en' => __('fields.name_en'),
            'layout' => __('fields.layout'),
            'has_side' => __('fields.has_side'),
        ];
    }

    /**
     * The Arabic name, tidied.
     */
    public function nameAr(): string
    {
        return $this->tidy((string) $this->validated('name_ar'));
    }

    /**
     * The English name, tidied; null when left empty.
     */
    public function nameEn(): ?string
    {
        $name = $this->tidy((string) $this->validated('name_en', ''));

        return $name === '' ? null : $name;
    }

    private function tidy(string $name): string
    {
        return (string) preg_replace('/\s+/u', ' ', trim($name));
    }

    private function unique(string $column): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($column): void {
            $own = $this->entry()?->getKey();

            $taken = DB::table($this->table())
                ->whereRaw($column === 'name_ar' ? 'lower(name_ar) = ?' : 'lower(name_en) = ?', [mb_strtolower($this->tidy((string) $value))])
                ->when($own !== null, fn ($query) => $query->where('id', '!=', $own))
                ->exists();

            if ($taken) {
                $fail(__('lists.errors.name_taken'));
            }
        };
    }
}
