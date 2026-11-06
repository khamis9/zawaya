import { toast } from 'sonner';
import { Combobox } from '@/components/combobox';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { getJson, HttpError, postJson } from '@/lib/http';
import { search, store } from '@/routes/areas';
import type { Reference } from '@/types';

type AreaComboboxProps = {
    value: Reference | null;
    onChange: (area: Reference | null) => void;
    id?: string;
    invalid?: boolean;
    required?: boolean;
    describedBy?: string;
    onBlur?: () => void;
    disabled?: boolean;
    clearable?: boolean;
};

/**
 * Pick an area by typing part of its name (Arabic letter variants match).
 * People allowed to (`areas.create`) can add a missing area on the spot; an
 * area that already exists under that name is reused instead.
 */
export function AreaCombobox({ value, onChange, ...props }: AreaComboboxProps) {
    const { t } = useTranslation();
    const { can } = useAuth();

    const create = async (name: string): Promise<Reference | null> => {
        try {
            const area = await postJson<Reference>(store.url(), { name });
            toast.success(t('areas.toasts.added', { name: area.name }));

            return area;
        } catch (error) {
            toast.error(
                (error instanceof HttpError && error.validationMessage) ||
                    t('common.something_went_wrong'),
            );

            return null;
        }
    };

    return (
        <Combobox<Reference>
            {...props}
            value={value}
            onChange={onChange}
            load={(query, signal) =>
                getJson<Reference[]>(
                    search.url({ query: { q: query } }),
                    signal,
                )
            }
            getKey={(area) => String(area.id)}
            renderValue={(area) => area.name}
            placeholder={t('areas.placeholder')}
            searchPlaceholder={t('areas.search_placeholder')}
            emptyText={() => t('areas.empty')}
            onCreate={can('areas.create') ? create : undefined}
            createLabel={(name) => t('areas.add_named', { name })}
            isExactMatch={(area, name) =>
                area.name.toLocaleLowerCase() === name.toLocaleLowerCase()
            }
        />
    );
}
