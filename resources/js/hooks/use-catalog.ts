import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import type { CatalogCategory, CatalogLayout, CatalogSize } from '@/types';

type Key = string | null | undefined;

export type UseCatalogReturn = {
    /** Every category, archived ones too, in the order they are listed. */
    categories: CatalogCategory[];
    sizes: CatalogSize[];
    /** Only what is offered for new data. */
    activeCategories: CatalogCategory[];
    activeSizes: CatalogSize[];
    /** The name in the user's language (the key itself when unknown). */
    categoryName: (key: Key) => string;
    sizeName: (key: Key) => string;
    /** The production-order layout of a category. */
    layoutOf: (key: Key) => CatalogLayout;
    sizeHasSide: (key: Key) => boolean;
    /**
     * What a picker lists: the offered entries, plus any archived one a record
     * already holds, so an old record still shows (and keeps) its value.
     */
    categoriesFor: (current?: readonly Key[]) => CatalogCategory[];
    sizesFor: (current?: readonly Key[]) => CatalogSize[];
};

/**
 * The managed product categories and living-room sizes (the shared `catalog`
 * prop): names in the user's language, layouts, and which entries are offered.
 */
export function useCatalog(): UseCatalogReturn {
    const { catalog } = usePage().props;

    return useMemo(() => {
        const categories = catalog?.categories ?? [];
        const sizes = catalog?.sizes ?? [];

        const categoryByKey = new Map<string, CatalogCategory>(
            categories.map((category) => [category.key, category]),
        );
        const sizeByKey = new Map<string, CatalogSize>(
            sizes.map((size) => [size.key, size]),
        );

        const offeredPlus = <T extends { key: string; archived: boolean }>(
            list: T[],
            current: readonly Key[],
        ): T[] =>
            list.filter(
                (entry) => !entry.archived || current.includes(entry.key),
            );

        return {
            categories,
            sizes,
            activeCategories: categories.filter((entry) => !entry.archived),
            activeSizes: sizes.filter((entry) => !entry.archived),
            categoryName: (key) =>
                key ? (categoryByKey.get(key)?.name ?? key) : '',
            sizeName: (key) => (key ? (sizeByKey.get(key)?.name ?? key) : ''),
            layoutOf: (key) =>
                (key ? categoryByKey.get(key)?.layout : undefined) ?? 'generic',
            sizeHasSide: (key) =>
                key ? (sizeByKey.get(key)?.has_side ?? false) : false,
            categoriesFor: (current = []) => offeredPlus(categories, current),
            sizesFor: (current = []) => offeredPlus(sizes, current),
        };
    }, [catalog]);
}
