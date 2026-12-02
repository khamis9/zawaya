import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { CatalogImage } from '@/components/images/catalog-image';
import { ModelPrice } from '@/components/models/model-price';
import { StatusBadge } from '@/components/status-badge';
import { useCatalog } from '@/hooks/use-catalog';
import { useTranslation } from '@/hooks/use-translation';
import { show } from '@/routes/models';
import type { FurnitureModel } from '@/types';

/**
 * A model in the catalog grid: photo, category, name and price. The whole
 * card opens the model (a stretched link, so keyboard users reach it too).
 */
export function ModelCard({ model }: { model: FurnitureModel }) {
    const { t } = useTranslation();
    const { categoryName } = useCatalog();

    return (
        <article className="group relative flex h-full flex-col overflow-hidden rounded-xl border bg-card shadow-soft transition-[box-shadow,translate] duration-200 ease-out hover:shadow-raised has-[a:focus-visible]:ring-[3px] has-[a:focus-visible]:ring-ring/45 motion-safe:hover:-translate-y-0.5">
            <CatalogImage
                image={model.photo}
                alt={model.name}
                className="aspect-[4/3]"
            />

            {(model.deleted_at || !model.is_active) && (
                <div className="absolute start-2.5 top-2.5">
                    <StatusBadge
                        variant="neutral"
                        className="bg-card/90 backdrop-blur-sm"
                    >
                        {t(
                            model.deleted_at
                                ? 'status.archived'
                                : 'status.inactive',
                        )}
                    </StatusBadge>
                </div>
            )}

            <div className="flex flex-1 flex-col gap-1 p-3.5 sm:p-4">
                <p className="text-xs font-medium text-muted-foreground">
                    {categoryName(model.category)}
                </p>
                <h3 className="line-clamp-2 text-[0.9375rem] leading-snug font-medium text-foreground">
                    <Link
                        href={show(model.id)}
                        className="outline-none after:absolute after:inset-0 after:content-['']"
                    >
                        {model.name}
                    </Link>
                </h3>
                <ModelPrice
                    model={model}
                    className="mt-auto pt-2 text-base font-semibold text-foreground sm:text-lg"
                />
            </div>
        </article>
    );
}

/**
 * The responsive card grid used by the catalog: two columns on phones, three
 * on tablets, four on wide screens.
 */
export function CardGrid({
    children,
    label,
}: {
    children: ReactNode;
    label: string;
}) {
    return (
        <ul
            aria-label={label}
            className="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 xl:grid-cols-4"
        >
            {children}
        </ul>
    );
}
