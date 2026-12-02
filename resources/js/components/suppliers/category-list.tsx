import { Badge } from '@/components/ui/badge';
import { useCatalog } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import type { ProductCategory } from '@/types';

/**
 * What a supplier supplies, as quiet chips. "Other" shows its note when there is one.
 * With `limit`, the rest collapse into a "+n" chip.
 */
export function CategoryList({
    categories,
    note,
    limit,
}: {
    categories: ProductCategory[];
    note?: string | null;
    limit?: number;
}) {
    const { t } = useTranslation();
    const { categoryName } = useCatalog();

    if (categories.length === 0) {
        return (
            <span className="text-sm text-muted-foreground">
                {t('suppliers.no_categories')}
            </span>
        );
    }

    const visible = limit ? categories.slice(0, limit) : categories;
    const hidden = categories.length - visible.length;

    return (
        <ul className="flex flex-wrap gap-1.5">
            {visible.map((category) => (
                <li key={category}>
                    <Badge variant="outline" className="font-normal">
                        {category === 'other' && note
                            ? `${categoryName(category)}: ${note}`
                            : categoryName(category)}
                    </Badge>
                </li>
            ))}
            {hidden > 0 && (
                <li>
                    <Badge variant="neutral" className="tabular">
                        +{hidden}
                    </Badge>
                </li>
            )}
        </ul>
    );
}
