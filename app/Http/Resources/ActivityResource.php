<?php

namespace App\Http\Resources;

use App\Models\Area;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

/**
 * One entry of an activity timeline: who did what, when, and which fields
 * changed (old → new), with ids and phones turned into readable values.
 *
 * @mixin Activity
 */
class ActivityResource extends JsonResource
{
    /**
     * Fields holding phone numbers (shown formatted).
     *
     * @var list<string>
     */
    private const array PHONE_FIELDS = ['phone', 'phone_secondary'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $changes = $this->attribute_changes ?? new Collection;
        $new = collect(Arr::wrap($changes->get('attributes')));
        $old = collect(Arr::wrap($changes->get('old')));

        return [
            'id' => $this->id,
            'event' => $this->event,
            'description' => $this->description,
            'at' => $this->created_at?->toIso8601String(),
            'causer' => $this->causer instanceof User ? ['id' => $this->causer->id, 'name' => $this->causer->name] : null,
            'subject' => $this->subjectSummary(),
            // Context for events without attribute changes (an area merge says what moved).
            'properties' => (object) ($this->properties?->only(['from', 'customers', 'suppliers'])->all() ?? []),
            'changes' => $this->event === 'created'
                ? []
                : $new->keys()->merge($old->keys())->unique()->values()->map(fn (string $field): array => [
                    'field' => $field,
                    'old' => $this->present($field, $old->get($field)),
                    'new' => $this->present($field, $new->get($field)),
                ])->all(),
        ];
    }

    /**
     * @return array{type: string, id: int|string|null, label: string}|null
     */
    private function subjectSummary(): ?array
    {
        $subject = $this->subject;

        if (! $subject instanceof Model) {
            return null;
        }

        $type = match (true) {
            $subject instanceof Customer => 'customer',
            $subject instanceof Supplier => 'supplier',
            $subject instanceof User => 'user',
            $subject instanceof Role => 'role',
            $subject instanceof Area => 'area',
            default => 'record',
        };

        return ['type' => $type, 'id' => $subject->getKey(), 'label' => (string) $subject->getAttribute('name')];
    }

    /**
     * A value ready for display (the frontend translates enum keys and booleans).
     */
    private function present(string $field, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (in_array($field, self::PHONE_FIELDS, true) && is_string($value)) {
            return Phone::format($value);
        }

        if ($field === 'area_id' && is_numeric($value)) {
            return Area::query()->whereKey((int) $value)->value('name') ?? '#'.$value;
        }

        return $value;
    }
}
