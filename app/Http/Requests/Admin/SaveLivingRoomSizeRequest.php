<?php

namespace App\Http\Requests\Admin;

use App\Models\LivingRoomSize;
use Illuminate\Database\Eloquent\Model;

/**
 * Add or edit a living-room size: its names and whether it has a side.
 */
class SaveLivingRoomSizeRequest extends SaveCatalogListEntryRequest
{
    protected function table(): string
    {
        return 'living_room_sizes';
    }

    protected function entry(): ?Model
    {
        $size = $this->route('size');

        return $size instanceof LivingRoomSize ? $size : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->nameRules(),
            'has_side' => ['required', 'boolean'],
        ];
    }

    public function hasSide(): bool
    {
        return (bool) $this->validated('has_side');
    }
}
