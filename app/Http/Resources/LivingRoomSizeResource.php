<?php

namespace App\Http\Resources;

use App\Models\LivingRoomSize;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A living-room size as the Settings screen manages it (both names, usage).
 *
 * @mixin LivingRoomSize
 */
class LivingRoomSizeResource extends JsonResource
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
            'has_side' => $this->has_side,
            'archived' => $this->archived_at !== null,
            'in_use' => $this->isInUse(),
        ];
    }
}
