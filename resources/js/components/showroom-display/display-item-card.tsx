import { Link } from '@inertiajs/react';
import {
    ArchiveRestore,
    BadgeCheck,
    MoreHorizontal,
    PackageMinus,
} from 'lucide-react';
import { useState } from 'react';
import { DateDisplay } from '@/components/date-display';
import { CatalogImage } from '@/components/images/catalog-image';
import { Money } from '@/components/money';
import { DisplayStatusBadge } from '@/components/showroom-display/display-status-badge';
import { DisplayStatusDialog } from '@/components/showroom-display/display-status-dialog';
import { Trans } from '@/components/trans';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { QuantityMark } from '@/components/showroom-display/quantity-mark';
import { displayedSummary, displayItemName } from '@/lib/catalog';
import { show } from '@/routes/showroom-display';
import type { DisplayStatus, ShowroomDisplayItem } from '@/types';

/**
 * The quick status actions for a display item, as menu items.
 */
export function useDisplayStatusActions(item: ShowroomDisplayItem) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const [target, setTarget] = useState<DisplayStatus | null>(null);
    const allowed = can('showroom_display.update') && item.deleted_at === null;

    const items = allowed
        ? [
              item.status === 'on_display' && (
                  <DropdownMenuItem
                      key="sold"
                      onSelect={() => setTarget('sold')}
                  >
                      <BadgeCheck aria-hidden="true" />
                      {t('showroom_display.mark_sold')}
                  </DropdownMenuItem>
              ),
              item.status === 'on_display' && (
                  <DropdownMenuItem
                      key="removed"
                      onSelect={() => setTarget('removed')}
                  >
                      <PackageMinus aria-hidden="true" />
                      {t('showroom_display.mark_removed')}
                  </DropdownMenuItem>
              ),
              item.status !== 'on_display' && (
                  <DropdownMenuItem
                      key="back"
                      onSelect={() => setTarget('on_display')}
                  >
                      <ArchiveRestore aria-hidden="true" />
                      {t('showroom_display.put_back')}
                  </DropdownMenuItem>
              ),
          ].filter(Boolean)
        : [];

    const dialog = allowed ? (
        <DisplayStatusDialog
            item={item}
            status={target}
            onOpenChange={(open) => !open && setTarget(null)}
        />
    ) : null;

    return { items, dialog };
}

/** When the item went on display, or was sold or removed. */
export function DisplayStatusLine({ item }: { item: ShowroomDisplayItem }) {
    const key =
        item.status === 'sold'
            ? 'showroom_display.sold_on'
            : item.status === 'removed'
              ? 'showroom_display.removed_on'
              : 'showroom_display.on_display_since';
    const date =
        item.status === 'on_display'
            ? item.displayed_on
            : (item.status_changed_on ?? item.displayed_on);

    return <Trans k={key} values={{ date: <DateDisplay value={date} /> }} />;
}

/**
 * A display item in the showroom grid: photo, status, model, what is shown,
 * colour and price, with quick status actions.
 */
export function DisplayItemCard({ item }: { item: ShowroomDisplayItem }) {
    const { t } = useTranslation();
    const { items, dialog } = useDisplayStatusActions(item);
    const name = displayItemName(item);

    return (
        <article className="group relative flex h-full flex-col overflow-hidden rounded-xl border bg-card shadow-soft transition-[box-shadow,translate] duration-200 ease-out hover:shadow-raised has-[a:focus-visible]:ring-[3px] has-[a:focus-visible]:ring-ring/45 motion-safe:hover:-translate-y-0.5">
            <CatalogImage
                image={item.image}
                alt={item.color ? `${name}, ${item.color}` : name}
                className="aspect-[4/3]"
            />

            <div className="absolute start-2.5 top-2.5">
                <DisplayStatusBadge
                    status={item.status}
                    saleChannel={item.sale_channel}
                    archived={item.deleted_at !== null}
                    className="bg-card/90 backdrop-blur-sm"
                />
            </div>

            {items.length > 0 && (
                <div className="absolute end-2 top-2 z-10">
                    <DropdownMenu modal={false}>
                        <DropdownMenuTrigger asChild>
                            <Button
                                variant="secondary"
                                size="icon-sm"
                                className="bg-card/90 shadow-soft backdrop-blur-sm"
                            >
                                <MoreHorizontal aria-hidden="true" />
                                <span className="sr-only">
                                    {t('common.actions_for', { name })}
                                </span>
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="min-w-48">
                            {items}
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            )}

            <div className="flex flex-1 flex-col gap-1 p-3.5 sm:p-4">
                <h3 className="line-clamp-2 text-[0.9375rem] leading-snug font-medium text-foreground">
                    <Link
                        href={show(item.id)}
                        className="outline-none after:absolute after:inset-0 after:content-['']"
                    >
                        {name}
                    </Link>
                    <QuantityMark item={item} />
                </h3>
                {!item.model && item.supplier_item && (
                    <p className="line-clamp-1 text-xs text-muted-foreground">
                        <bdi>
                            {t('showroom_display.supplier_label', {
                                name: item.supplier_item.supplier.name ?? '',
                            })}
                        </bdi>
                    </p>
                )}
                <p className="line-clamp-2 text-xs text-muted-foreground">
                    <bdi>{displayedSummary(item, t)}</bdi>
                </p>
                {item.color && (
                    <p className="text-sm text-foreground">{item.color}</p>
                )}
                {item.status === 'sold' && item.sold_customer && (
                    <p className="line-clamp-1 text-xs text-muted-foreground">
                        {t('showroom_display.sold_to')}:{' '}
                        <bdi className="text-foreground">
                            {item.sold_customer.name}
                        </bdi>
                    </p>
                )}
                <div className="mt-auto flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5 pt-2">
                    {item.price !== undefined && (
                        <Money
                            amount={item.price}
                            className="text-base font-semibold text-foreground sm:text-lg"
                        />
                    )}
                    <span className="text-xs text-muted-foreground">
                        <DisplayStatusLine item={item} />
                    </span>
                </div>
            </div>
            {dialog}
        </article>
    );
}
