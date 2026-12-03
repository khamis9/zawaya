import { Combobox } from '@/components/combobox';
import { CatalogImage } from '@/components/images/catalog-image';
import { Money } from '@/components/money';
import { useCatalog } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import { getJson } from '@/lib/http';
import { search } from '@/routes/supplier-items';
import type { SupplierItem } from '@/types';

type SupplierItemPickerProps = {
    value: SupplierItem | null;
    onChange: (item: SupplierItem | null) => void;
    /** Only this supplier's items. */
    supplierId: number | null;
    id?: string;
};

/**
 * Choose an item of a supplier's catalog, with its photo and buy price (when
 * the viewer may see it).
 */
export function SupplierItemPicker({
    value,
    onChange,
    supplierId,
    id,
}: SupplierItemPickerProps) {
    const { t } = useTranslation();
    const { categoryName } = useCatalog();

    return (
        <Combobox<SupplierItem>
            id={id}
            value={value}
            onChange={onChange}
            clearable
            load={(query, signal) =>
                getJson<SupplierItem[]>(
                    search.url({
                        query: {
                            q: query,
                            ...(supplierId ? { supplier_id: supplierId } : {}),
                        },
                    }),
                    signal,
                )
            }
            getKey={(item) => String(item.id)}
            renderValue={(item) => (
                <span className="truncate">
                    <bdi>{item.name}</bdi>
                </span>
            )}
            renderOption={(item) => (
                <span className="flex w-full min-w-0 items-center gap-3">
                    <CatalogImage
                        image={item.images?.[0] ?? null}
                        alt=""
                        className="size-11 shrink-0 rounded-md"
                    />
                    <span className="min-w-0 flex-1">
                        <span className="block truncate font-medium text-foreground">
                            <bdi>{item.name}</bdi>
                        </span>
                        <span className="block text-xs text-muted-foreground">
                            {item.category && categoryName(item.category)}
                        </span>
                    </span>
                    {item.buy_price && (
                        <Money
                            amount={item.buy_price}
                            className="shrink-0 text-sm text-foreground"
                        />
                    )}
                </span>
            )}
            placeholder={t('supplier_items.picker_placeholder')}
            searchPlaceholder={t('supplier_items.search_placeholder')}
            emptyText={() => t('supplier_items.picker_empty')}
            groupHeading={() => t('modules.supplier_items.title')}
        />
    );
}
