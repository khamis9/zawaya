import { Deferred, Link } from '@inertiajs/react';
import { Store } from 'lucide-react';
import { CatalogImage } from '@/components/images/catalog-image';
import { DateDisplay } from '@/components/date-display';
import { EmptyState } from '@/components/empty-state';
import { Money } from '@/components/money';
import { Skeleton } from '@/components/ui/skeleton';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { displayedSummary } from '@/lib/catalog';
import { show as preformShow } from '@/routes/preforms';
import { show } from '@/routes/showroom-display';
import type { ShowroomDisplayItem } from '@/types';

/**
 * The Showroom tab of a customer: the display pieces they bought off the
 * showroom floor, newest first, with the preform they were sold on, if any.
 */
export function ShowroomPurchasesTab({
    items,
}: {
    /** The deferred `display_items` prop. */
    items: ShowroomDisplayItem[] | undefined;
}) {
    const { t } = useTranslation();
    const { can } = useAuth();

    return (
        <section className="rounded-xl border bg-card p-5 shadow-soft sm:p-6">
            <Deferred
                data="display_items"
                fallback={<Skeleton className="h-16 w-full" />}
            >
                {items && items.length > 0 ? (
                    <ul className="divide-y">
                        {items.map((item) => {
                            const name = item.model?.name ?? '';

                            return (
                                <li
                                    key={item.id}
                                    className="flex flex-wrap items-center gap-x-4 gap-y-2 py-3 first:pt-0 last:pb-0"
                                >
                                    <CatalogImage
                                        image={item.image}
                                        alt=""
                                        className="size-14 shrink-0 rounded-lg"
                                    />
                                    <div className="min-w-48 flex-1 space-y-1">
                                        <Link
                                            href={show(item.id)}
                                            className="touch-hitbox font-medium text-foreground underline-offset-4 hover:underline"
                                        >
                                            <bdi>{name}</bdi>
                                        </Link>
                                        <p className="flex flex-wrap gap-x-3 text-xs text-muted-foreground">
                                            <bdi>
                                                {displayedSummary(item, t)}
                                            </bdi>
                                            {item.color && (
                                                <bdi>{item.color}</bdi>
                                            )}
                                            {item.status_changed_on && (
                                                <span>
                                                    {t(
                                                        'showroom_display.date_sold',
                                                    )}
                                                    :{' '}
                                                    <DateDisplay
                                                        value={
                                                            item.status_changed_on
                                                        }
                                                    />
                                                </span>
                                            )}
                                            {item.sold_preform &&
                                                (can('preforms.view') ? (
                                                    <Link
                                                        href={preformShow(
                                                            item.sold_preform
                                                                .id,
                                                        )}
                                                        className="text-caramel-ink tabular underline-offset-4 hover:underline"
                                                    >
                                                        #
                                                        {
                                                            item.sold_preform
                                                                .number
                                                        }
                                                    </Link>
                                                ) : (
                                                    <span className="tabular">
                                                        #
                                                        {
                                                            item.sold_preform
                                                                .number
                                                        }
                                                    </span>
                                                ))}
                                        </p>
                                    </div>
                                    <Money
                                        amount={item.price}
                                        className="font-medium"
                                    />
                                </li>
                            );
                        })}
                    </ul>
                ) : (
                    <EmptyState
                        variant="plain"
                        icon={Store}
                        title={t('customers.showroom_empty_title')}
                        description={t('customers.showroom_empty_description')}
                        className="py-8"
                    />
                )}
            </Deferred>
        </section>
    );
}
