import { Combobox } from '@/components/combobox';
import { useTranslation } from '@/hooks/use-translation';
import { getJson } from '@/lib/http';
import { search } from '@/routes/preforms';
import type { PreformOption } from '@/types';

type PreformPickerProps = {
    value: PreformOption | null;
    onChange: (preform: PreformOption | null) => void;
    id?: string;
    invalid?: boolean;
    describedBy?: string;
    onBlur?: () => void;
    disabled?: boolean;
    /** Only this customer's preforms (a maintenance request's original sale). */
    customerId?: number;
};

/**
 * Choose a live preform by its number or its customer's name or phone.
 */
export function PreformPicker({
    value,
    onChange,
    customerId,
    ...props
}: PreformPickerProps) {
    const { t } = useTranslation();

    return (
        <Combobox<PreformOption>
            {...props}
            value={value}
            onChange={onChange}
            clearable
            load={(query, signal) =>
                getJson<PreformOption[]>(
                    search.url({
                        query: {
                            q: query,
                            ...(customerId ? { customer: customerId } : {}),
                        },
                    }),
                    signal,
                )
            }
            getKey={(preform) => String(preform.id)}
            renderValue={(preform) => (
                <span className="flex min-w-0 items-center gap-2">
                    <span className="tabular">#{preform.number}</span>
                    <span className="truncate text-muted-foreground">
                        <bdi>{preform.customer_name}</bdi>
                    </span>
                </span>
            )}
            renderOption={(preform) => (
                <span className="flex w-full min-w-0 items-center gap-3">
                    <span className="font-medium text-foreground tabular">
                        #{preform.number}
                    </span>
                    <span className="min-w-0 flex-1 truncate text-sm text-muted-foreground">
                        <bdi>{preform.customer_name}</bdi>
                    </span>
                </span>
            )}
            placeholder={t('supplier_orders.preform_placeholder')}
            searchPlaceholder={t('supplier_orders.preform_search')}
            emptyText={(query) =>
                query === ''
                    ? t('table.empty_title')
                    : t('supplier_orders.preform_empty', { query })
            }
            groupHeading={(query) =>
                query === ''
                    ? t('supplier_orders.preforms_recent')
                    : t('customers.picker.results')
            }
        />
    );
}
