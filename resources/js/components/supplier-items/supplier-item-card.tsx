import { Link } from '@inertiajs/react';
import { CatalogImage } from '@/components/images/catalog-image';
import { Money } from '@/components/money';
import { StatusBadge } from '@/components/status-badge';
import { SupplierItemActions } from '@/components/supplier-items/supplier-item-actions';
import { useAuth } from '@/hooks/use-auth';
import { useCatalog } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import { show as supplierShow } from '@/routes/suppliers';
import type { SupplierItem } from '@/types';

/** One catalog item: photo, name, supplier, prices and its actions. */
export function SupplierItemCard({
    item,
    showSupplier = true,
}: {
    item: SupplierItem;
    showSupplier?: boolean;
}) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const { categoryName } = useCatalog();

    return (
        <article className="flex h-full flex-col overflow-hidden rounded-xl border bg-card shadow-soft">
            <CatalogImage
                image={item.images?.[0] ?? null}
                alt={item.name}
                className="aspect-[4/3]"
            />
            <div className="flex flex-1 flex-col gap-1 p-3.5 sm:p-4">
                <div className="flex items-start justify-between gap-2">
                    <h3 className="line-clamp-2 text-[0.9375rem] leading-snug font-medium">
                        <bdi>{item.name}</bdi>
                    </h3>
                    <SupplierItemActions item={item} />
                </div>
                {item.category && (
                    <p className="text-xs font-medium text-muted-foreground">
                        {categoryName(item.category)}
                    </p>
                )}
                {showSupplier &&
                    item.supplier &&
                    (can('suppliers.view') ? (
                        <Link
                            href={supplierShow(item.supplier.id)}
                            className="touch-hitbox text-sm text-caramel-ink underline-offset-4 hover:underline"
                        >
                            <bdi>{item.supplier.name}</bdi>
                        </Link>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            <bdi>{item.supplier.name}</bdi>
                        </p>
                    ))}
                {item.archived_at && (
                    <StatusBadge variant="neutral" className="self-start">
                        {t('status.archived')}
                    </StatusBadge>
                )}
                <SupplierItemPrices item={item} />
            </div>
        </article>
    );
}

/** The prices the viewer was sent; the others are absent. */
function SupplierItemPrices({ item }: { item: SupplierItem }) {
    const { t } = useTranslation();
    const prices = (
        [
            ['fields.buy_price', item.buy_price],
            ['fields.wholesale_price', item.wholesale_price],
            ['fields.retail_price', item.retail_price],
        ] as const
    ).filter(([, amount]) => Boolean(amount));

    if (prices.length === 0) {
        return null;
    }

    return (
        <dl className="mt-auto grid gap-0.5 pt-2 text-sm">
            {prices.map(([label, amount]) => (
                <div key={label} className="flex justify-between gap-2">
                    <dt className="text-muted-foreground">{t(label)}</dt>
                    <dd>
                        <Money amount={amount} className="font-medium" />
                    </dd>
                </div>
            ))}
        </dl>
    );
}
