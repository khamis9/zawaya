<?php

namespace App\Http\Resources;

use App\Models\ProductCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A category as the Settings screen manages it (both names, usage).
 *
 * @mixin ProductCategory
 */
class ProductCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'name' => $this->name(),
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'layout' => $this->layout->value,
            'archived' => $this->archived_at !== null,
            'in_use' => $this->isInUse(),
        ];
    }
}
