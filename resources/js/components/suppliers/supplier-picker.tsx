import { Combobox } from '@/components/combobox';
import { PhoneLink } from '@/components/phone-link';
import { useTranslation } from '@/hooks/use-translation';
import { getJson } from '@/lib/http';
import { search } from '@/routes/suppliers';
import type { Reference, Supplier } from '@/types';

/** A supplier as the picker holds it: the saved order only knows the name. */
export type SupplierOption = Reference & Partial<Pick<Supplier, 'phone'>>;

type SupplierPickerProps = {
    value: SupplierOption | null;
    onChange: (supplier: SupplierOption | null) => void;
    id?: string;
    invalid?: boolean;
    required?: boolean;
    describedBy?: string;
    onBlur?: () => void;
    disabled?: boolean;
};

/**
 * Choose an active supplier by name, contact or phone.
 */
export function SupplierPicker({
    value,
    onChange,
    ...props
}: SupplierPickerProps) {
    const { t } = useTranslation();

    return (
        <Combobox<SupplierOption>
            {...props}
            value={value}
            onChange={onChange}
            load={(query, signal) =>
                getJson<Supplier[]>(search.url({ query: { q: query } }), signal)
            }
            getKey={(supplier) => String(supplier.id)}
            renderValue={(supplier) => (
                <span className="truncate">
                    <bdi>{supplier.name}</bdi>
                </span>
            )}
            renderOption={(supplier) => (
                <span className="flex w-full min-w-0 flex-col">
                    <span className="truncate font-medium text-foreground">
                        <bdi>{supplier.name}</bdi>
                    </span>
                    {supplier.phone && (
                        <PhoneLink
                            phone={supplier.phone}
                            className="text-xs text-muted-foreground"
                        />
                    )}
                </span>
            )}
            placeholder={t('supplier_orders.supplier_placeholder')}
            searchPlaceholder={t('suppliers.search_placeholder')}
            emptyText={(query) =>
                query === ''
                    ? t('table.empty_title')
                    : t('supplier_orders.supplier_empty', { query })
            }
            groupHeading={(query) =>
                query === ''
                    ? t('supplier_orders.suppliers_all')
                    : t('customers.picker.results')
            }
        />
    );
}
