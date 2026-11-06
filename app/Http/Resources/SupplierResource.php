<?php

namespace App\Http\Resources;

use App\Enums\ProductCategory;
use App\Models\Supplier;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Supplier
 */
class SupplierResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'contact_person' => $this->contact_person,
            'phone' => Phone::present($this->phone),
            'phone_secondary' => Phone::present($this->phone_secondary),
            'area' => $this->whenLoaded('area', fn () => $this->area === null ? null : ['id' => $this->area->id, 'name' => $this->area->name]),
            'area_id' => $this->area_id,
            'address' => $this->address,
            'categories' => $this->categories->map(fn (ProductCategory $category): string => $category->value)->values()->all(),
            'categories_note' => $this->categories_note,
            'notes' => $this->notes,
            'is_active' => $this->is_active,
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
