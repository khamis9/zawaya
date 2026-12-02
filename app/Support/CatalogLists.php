<?php

namespace App\Support;

use App\Enums\ProductionOrderType;
use App\Models\LivingRoomSize;
use App\Models\ProductCategory;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/**
 * The managed lists of product categories and living-room sizes, read once per
 * request. Records store a list entry's `key`; everything that needs its name,
 * its layout or whether it is still offered asks here.
 *
 * Archived entries stay in the lists (old records keep their name) but are not
 * offered for new data: validation takes `categoryRule()` / `sizeRule()`, which
 * allow an archived key only where a record already holds it.
 */
class CatalogLists
{
    /** @var Collection<string, ProductCategory>|null */
    private ?Collection $categories = null;

    /** @var Collection<string, LivingRoomSize>|null */
    private ?Collection $sizes = null;

    public function forget(): void
    {
        $this->categories = null;
        $this->sizes = null;
    }

    /**
     * Every category, archived too, in the order they are listed, by key.
     *
     * @return Collection<string, ProductCategory>
     */
    public function categories(): Collection
    {
        return $this->categories ??= ProductCategory::query()->orderBy('sort_order')->orderBy('id')->get()->keyBy('key');
    }

    /**
     * Every size, archived too, in the order they are listed, by key.
     *
     * @return Collection<string, LivingRoomSize>
     */
    public function sizes(): Collection
    {
        return $this->sizes ??= LivingRoomSize::query()->orderBy('sort_order')->orderBy('id')->get()->keyBy('key');
    }

    /**
     * @return Collection<string, ProductCategory>
     */
    public function activeCategories(): Collection
    {
        return $this->categories()->filter(fn (ProductCategory $category): bool => $category->archived_at === null);
    }

    /**
     * @return Collection<string, LivingRoomSize>
     */
    public function activeSizes(): Collection
    {
        return $this->sizes()->filter(fn (LivingRoomSize $size): bool => $size->archived_at === null);
    }

    public function categoryName(?string $key): ?string
    {
        if ($key === null || $key === '') {
            return null;
        }

        return $this->categories()->get($key)?->name() ?? $key;
    }

    public function sizeName(?string $key): ?string
    {
        if ($key === null || $key === '') {
            return null;
        }

        return $this->sizes()->get($key)?->name() ?? $key;
    }

    /**
     * The production-order layout a category uses (generic when unknown or none).
     */
    public function layoutFor(?string $key): ProductionOrderType
    {
        return ($key === null ? null : $this->categories()->get($key)?->layout) ?? ProductionOrderType::Generic;
    }

    public function sizeHasSide(?string $key): bool
    {
        return $key !== null && $this->sizes()->get($key)?->has_side === true;
    }

    /**
     * Keys of every category, archived ones included (for filters).
     *
     * @return list<string>
     */
    public function categoryKeys(): array
    {
        return array_values($this->categories()->keys()->all());
    }

    /**
     * A category key that is offered, or one the record already holds.
     *
     * @param  iterable<string|null>  $alsoAllowed
     */
    public function categoryRule(iterable $alsoAllowed = []): In
    {
        return Rule::in($this->allowed(array_values($this->activeCategories()->keys()->all()), $alsoAllowed));
    }

    /**
     * A size key that is offered, or one the record already holds.
     *
     * @param  iterable<string|null>  $alsoAllowed
     */
    public function sizeRule(iterable $alsoAllowed = []): In
    {
        return Rule::in($this->allowed(array_values($this->activeSizes()->keys()->all()), $alsoAllowed));
    }

    /**
     * What the pages need: names in the user's language, layouts and flags.
     *
     * @return array{categories: list<array{key: string, name: string, layout: string, archived: bool}>, sizes: list<array{key: string, name: string, has_side: bool, archived: bool}>}
     */
    public function forClient(): array
    {
        return [
            'categories' => array_values($this->categories()->map(fn (ProductCategory $category): array => [
                'key' => $category->key,
                'name' => $category->name(),
                'layout' => $category->layout->value,
                'archived' => $category->archived_at !== null,
            ])->all()),
            'sizes' => array_values($this->sizes()->map(fn (LivingRoomSize $size): array => [
                'key' => $size->key,
                'name' => $size->name(),
                'has_side' => $size->has_side,
                'archived' => $size->archived_at !== null,
            ])->all()),
        ];
    }

    /**
     * @param  list<string>  $offered
     * @param  iterable<string|null>  $alsoAllowed
     * @return list<string>
     */
    private function allowed(array $offered, iterable $alsoAllowed): array
    {
        $keys = $offered;

        foreach ($alsoAllowed as $key) {
            if (is_string($key) && $key !== '') {
                $keys[] = $key;
            }
        }

        return array_values(array_unique($keys));
    }
}
