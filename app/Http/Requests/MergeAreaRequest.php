<?php

namespace App\Http\Requests;

use App\Models\Area;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Merge an area into another one: its customers and suppliers move to the target.
 */
class MergeAreaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $area = $this->route('area');

        return [
            'target_id' => [
                'required',
                'integer',
                Rule::exists('areas', 'id'),
                Rule::notIn([$area instanceof Area ? $area->id : 0]),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['target_id' => __('areas.merge_into')];
    }

    public function target(): Area
    {
        return Area::query()->findOrFail((int) $this->validated('target_id'));
    }
}
