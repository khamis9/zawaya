import { Combobox } from '@/components/combobox';
import { CatalogImage } from '@/components/images/catalog-image';
import { ModelPrice } from '@/components/models/model-price';
import { useCatalog } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import { getJson } from '@/lib/http';
import { search } from '@/routes/models';
import type { FurnitureModel } from '@/types';

type ModelPickerProps = {
    value: FurnitureModel | null;
    onChange: (model: FurnitureModel | null) => void;
    id?: string;
    invalid?: boolean;
    required?: boolean;
    describedBy?: string;
    onBlur?: () => void;
    disabled?: boolean;
    defaultOpen?: boolean;
    /** Let the user clear the choice (a model is optional). */
    clearable?: boolean;
};

/**
 * Choose an active model by name, with its photo, category and price. The
 * models come with their pieces, so the caller can offer them right away.
 */
export function ModelPicker({ value, onChange, ...props }: ModelPickerProps) {
    const { t } = useTranslation();
    const { categoryName } = useCatalog();

    return (
        <Combobox<FurnitureModel>
            {...props}
            value={value}
            onChange={onChange}
            load={(query, signal) =>
                getJson<FurnitureModel[]>(
                    search.url({ query: { q: query } }),
                    signal,
                )
            }
            getKey={(model) => String(model.id)}
            renderValue={(model) => (
                <span className="flex items-center gap-2">
                    <CatalogImage
                        image={model.photo}
                        alt=""
                        className="size-6 shrink-0 rounded"
                    />
                    <span className="truncate">{model.name}</span>
                </span>
            )}
            renderOption={(model) => (
                <span className="flex w-full min-w-0 items-center gap-3">
                    <CatalogImage
                        image={model.photo}
                        alt=""
                        className="size-11 shrink-0 rounded-md"
                    />
                    <span className="min-w-0 flex-1">
                        <span className="block truncate font-medium text-foreground">
                            {model.name}
                        </span>
                        <span className="block text-xs text-muted-foreground">
                            {categoryName(model.category)}
                        </span>
                    </span>
                    <ModelPrice
                        model={model}
                        className="shrink-0 text-sm text-foreground"
                    />
                </span>
            )}
            placeholder={t('showroom_display.model_placeholder')}
            searchPlaceholder={t('models.search_placeholder')}
            emptyText={() => t('showroom_display.model_empty')}
            groupHeading={() => t('showroom_display.model_results')}
        />
    );
}
