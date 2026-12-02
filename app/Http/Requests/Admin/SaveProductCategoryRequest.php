<?php

namespace App\Http\Requests\Admin;

use App\Enums\ProductionOrderType;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Add or edit a product category: its names and the production-order layout.
 */
class SaveProductCategoryRequest extends SaveCatalogListEntryRequest
{
    protected function table(): string
    {
        return 'product_categories';
    }

    protected function entry(): ?Model
    {
        $category = $this->route('category');

        return $category instanceof ProductCategory ? $category : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->nameRules(),
            'layout' => ['required', Rule::enum(ProductionOrderType::class)],
        ];
    }

    public function layout(): ProductionOrderType
    {
        return ProductionOrderType::from((string) $this->validated('layout'));
    }
}
