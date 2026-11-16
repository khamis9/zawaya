<?php

namespace App\Http\Resources;

use App\Models\MaintenanceRequest;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * An after-sales request with its customer's phone and area (the paper form's
 * columns). There is no money on a request.
 *
 * @mixin MaintenanceRequest
 */
class MaintenanceRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customer_id' => $this->customer_id,
            'customer' => $this->whenLoaded('customer', fn () => [
                'id' => $this->customer->id,
                'name' => $this->customer->name,
                'phone' => Phone::present($this->customer->phone),
                'area' => $this->customer->relationLoaded('area') ? $this->customer->area->name : null,
                'address' => $this->customer->address,
                'floor' => $this->customer->floor,
                'archived' => $this->customer->trashed(),
            ]),
            'preform_id' => $this->preform_id,
            'preform' => $this->whenLoaded('preform', fn () => $this->preform === null ? null : [
                'id' => $this->preform->id,
                'number' => $this->preform->number,
                'customer_id' => $this->preform->customer_id,
            ]),
            'requested_on' => $this->requested_on->toDateString(),
            'visit_on' => $this->visit_on?->toDateString(),
            'details' => $this->details,
            'handled_by' => $this->handled_by,
            'status' => $this->status->value,
            'completed_on' => $this->completed_on?->toDateString(),
            'resolution_note' => $this->resolution_note,
            'cancel_reason' => $this->cancel_reason,
            'images' => $this->whenLoaded('media', fn () => array_values($this->getMedia('images')
                ->map(fn (Media $media): ImageResource => new ImageResource($media))
                ->all())),
            'editable' => $this->isEditable(),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'created_at' => $this->created_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
