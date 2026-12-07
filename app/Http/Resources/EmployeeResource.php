<?php

namespace App\Http\Resources;

use App\Enums\PermissionName;
use App\Models\Employee;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * @mixin Employee
 */
class EmployeeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'father_name' => $this->father_name,
            'mother_name' => $this->mother_name,
            'phone' => Phone::present($this->phone),
            'phone_secondary' => Phone::present($this->phone_secondary),
            'address' => $this->address,
            'marital_status' => $this->marital_status?->value,
            // Pay is for whoever manages employees; the key is absent otherwise.
            'salary' => $this->when((bool) $request->user()?->can(PermissionName::EmployeesManage->value), fn () => $this->salary),
            'previous_workplace' => $this->previous_workplace,
            'notes' => $this->notes,
            'is_active' => $this->is_active,
            'images' => $this->whenLoaded('media', fn (): array => array_values($this->getMedia('images')
                ->map(fn (Media $media): array => (new ImageResource($media))->resolve($request))
                ->all())),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
