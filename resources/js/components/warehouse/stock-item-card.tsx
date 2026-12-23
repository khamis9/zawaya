import { Link } from '@inertiajs/react';
import {
    ArchiveRestore,
    BadgeCheck,
    MapPin,
    MoreHorizontal,
    PackageMinus,
    Store,
} from 'lucide-react';
import { useState } from 'react';
import { DateDisplay } from '@/components/date-display';
import { CatalogImage } from '@/components/images/catalog-image';
import { Trans } from '@/components/trans';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UndoIcon } from '@/components/undo-icon';
import { PutInShowroomDialog } from '@/components/warehouse/put-in-showroom-dialog';
import { ReturnToShowroomDialog } from '@/components/warehouse/return-to-showroom-dialog';
import { StockStatusBadge } from '@/components/warehouse/stock-status-badge';
import { StockStatusDialog } from '@/components/warehouse/stock-status-dialog';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { listSeparator } from '@/lib/format';
import { show } from '@/routes/warehouse/stock';
import type { StockItem, StockStatus } from '@/types';

/** Stock that left the showroom floor can go back to it (needs both permissions). */
export function canReturnToShowroom(
    item: StockItem,
    can: (
        permission: 'warehouse.update' | 'showroom_display.update',
    ) => boolean,
): boolean {
    return (
        can('warehouse.update') &&
        can('showroom_display.update') &&
        item.deleted_at === null &&
        item.status === 'in_stock' &&
        item.showroom_display_item?.status === 'removed'
    );
}

/**
 * Showroom stock in the warehouse can be put on the showroom floor (stock that
 * came from the floor goes back with "Return to showroom" instead). Needs both
 * permissions; the server checks again.
 */
export function canPutInShowroom(
    item: StockItem,
    can: (
        permission: 'warehouse.update' | 'showroom_display.create',
    ) => boolean,
): boolean {
    return (
        can('warehouse.update') &&
        can('showroom_display.create') &&
        item.deleted_at === null &&
        item.status === 'in_stock' &&
        item.kind === 'showroom_stock' &&
        item.showroom_display_item == null
    );
}

/**
 * The quick status actions for a stock item, as menu items, with their dialog.
 */
export function useStockStatusActions(item: StockItem) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const [target, setTarget] = useState<StockStatus | null>(null);
    const [returning, setReturning] = useState(false);
    const [putting, setPutting] = useState(false);
    const allowed = can('warehouse.update') && item.deleted_at === null;
    const returnable = canReturnToShowroom(item, can);
    const puttable = canPutInShowroom(item, can);

    const items = allowed
        ? [
              item.status === 'in_stock' && (
                  <DropdownMenuItem
                      key="sold"
                      onSelect={() => setTarget('sold')}
                  >
                      <BadgeCheck aria-hidden="true" />
                      {t('warehouse.stock.mark_sold')}
                  </DropdownMenuItem>
              ),
              item.status === 'in_stock' && (
                  <DropdownMenuItem
                      key="removed"
                      onSelect={() => setTarget('removed')}
                  >
                      <PackageMinus aria-hidden="true" />
                      {t('warehouse.stock.mark_removed')}
                  </DropdownMenuItem>
              ),
              puttable && (
                  <DropdownMenuItem key="put" onSelect={() => setPutting(true)}>
                      <Store aria-hidden="true" />
                      {t('warehouse.stock.put_in_showroom')}
                  </DropdownMenuItem>
              ),
              returnable && (
                  <DropdownMenuItem
                      key="return"
                      onSelect={() => setReturning(true)}
                  >
                      <UndoIcon aria-hidden="true" />
                      {t('warehouse.stock.return_to_showroom')}
                  </DropdownMenuItem>
              ),
              item.status !== 'in_stock' && (
                  <DropdownMenuItem
                      key="back"
                      onSelect={() => setTarget('in_stock')}
                  >
                      <ArchiveRestore aria-hidden="true" />
                      {t('warehouse.stock.put_back')}
                  </DropdownMenuItem>
              ),
          ].filter(Boolean)
        : [];

    const dialog = allowed ? (
        <>
            <StockStatusDialog
                item={item}
                status={target}
                onOpenChange={(open) => !open && setTarget(null)}
            />
            {puttable && (
                <PutInShowroomDialog
                    item={item}
                    open={putting}
                    onOpenChange={setPutting}
                />
            )}
            {returnable && (
                <ReturnToShowroomDialog
                    item={item}
                    open={returning}
                    onOpenChange={setReturning}
                />
            )}
        </>
    ) : null;

    return { items, dialog };
}

/** The row's "⋯" menu with the status actions (nothing when there are none). */
export function StockRowActions({ item }: { item: StockItem }) {
    const { t } = useTranslation();
    const { items, dialog } = useStockStatusActions(item);

    if (items.length === 0) {
        return null;
    }

    return (
        <>
            <DropdownMenu modal={false}>
                <DropdownMenuTrigger asChild>
                    <Button variant="ghost" size="icon-sm">
                        <MoreHorizontal aria-hidden="true" />
                        <span className="sr-only">
                            {t('common.actions_for', { name: item.name })}
                        </span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="min-w-48">
                    {items}
                </DropdownMenuContent>
            </DropdownMenu>
            {dialog}
        </>
    );
}

/** When the item came in, or was sold or removed. */
export function StockStatusLine({ item }: { item: StockItem }) {
    const key =
        item.status === 'sold'
            ? 'warehouse.stock.sold_on'
            : item.status === 'removed'
              ? 'warehouse.stock.removed_on'
              : 'warehouse.stock.in_since';
    const date =
        item.status === 'in_stock'
            ? item.stocked_on
            : (item.status_changed_on ?? item.stocked_on);

    return <Trans k={key} values={{ date: <DateDisplay value={date} /> }} />;
}

/**
 * A stock item in the grid: photo, status, name, what it is made of, colour,
 * place and quantity, with quick status actions.
 */
export function StockItemCard({ item }: { item: StockItem }) {
    const { t, locale } = useTranslation();
    const { items, dialog } = useStockStatusActions(item);

    return (
        <article className="group relative flex h-full flex-col overflow-hidden rounded-xl border bg-card shadow-soft transition-[box-shadow,translate] duration-200 ease-out hover:shadow-raised has-[a:focus-visible]:ring-[3px] has-[a:focus-visible]:ring-ring/45 motion-safe:hover:-translate-y-0.5">
            <CatalogImage
                image={item.image}
                alt={item.color ? `${item.name}, ${item.color}` : item.name}
                className="aspect-[4/3]"
            />

            <div className="absolute start-2.5 top-2.5">
                <StockStatusBadge
                    status={item.status}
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
                                    {t('common.actions_for', {
                                        name: item.name,
                                    })}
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
                        <bdi>{item.name}</bdi>
                    </Link>
                </h3>
                {item.kind === 'customer_goods' && item.customer && (
                    <p className="line-clamp-1 text-xs font-medium text-caramel-ink">
                        <bdi>{item.customer.name}</bdi>
                        {item.preform && ` · #${item.preform.number}`}
                    </p>
                )}
                {item.pieces && item.pieces.length > 0 && (
                    <p className="line-clamp-2 text-xs text-muted-foreground">
                        <bdi>
                            {item.pieces
                                .map(
                                    (piece) =>
                                        `${piece.quantity} × ${piece.name}`,
                                )
                                .join(listSeparator(locale))}
                        </bdi>
                    </p>
                )}
                {item.color && (
                    <p className="text-sm text-foreground">
                        <bdi>{item.color}</bdi>
                    </p>
                )}
                {item.location && (
                    <p className="flex items-center gap-1 text-xs text-muted-foreground">
                        <MapPin aria-hidden="true" className="size-3.5" />
                        <bdi>{item.location}</bdi>
                    </p>
                )}
                <div className="mt-auto flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5 pt-2">
                    <span className="text-base font-semibold text-foreground tabular sm:text-lg">
                        {t('warehouse.stock.quantity_units', {
                            count: item.quantity,
                        })}
                    </span>
                    <span className="text-xs text-muted-foreground">
                        <StockStatusLine item={item} />
                    </span>
                </div>
            </div>
            {dialog}
        </article>
    );
}
