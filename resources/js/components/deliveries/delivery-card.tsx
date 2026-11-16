import { Link } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    Check,
    Clock,
    ExternalLink,
    GripVertical,
    MoreHorizontal,
    NotebookPen,
    Pause,
    StickyNote,
} from 'lucide-react';
import type { PointerEvent as ReactPointerEvent } from 'react';
import { LineSummaryList } from '@/components/line-summary';
import { Money } from '@/components/money';
import { PhoneLink } from '@/components/phone-link';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { toCents } from '@/lib/preforms';
import { cn } from '@/lib/utils';
import type { ReactNode } from 'react';
import { show } from '@/routes/preforms';
import type { Delivery } from '@/types';
import type { DeliveryDialogKind } from './delivery-dialogs';

type DeliveryCardProps = {
    delivery: Delivery;
    /** The day the card is shown in (yyyy-MM-dd), for drag and drop. */
    day: string;
    /** 1-based place in the day's route. */
    place: number;
    isFirst: boolean;
    isLast: boolean;
    /** The narrow version for the strip's columns. */
    compact?: boolean;
    /** Where a dragged card would land relative to this one. */
    dropEdge?: 'before' | 'after' | null;
    dragging?: boolean;
    onMove: (direction: -1 | 1) => void;
    onAction: (kind: DeliveryDialogKind) => void;
    /** Pointer down on the drag handle. */
    onDragStart: (event: ReactPointerEvent<HTMLElement>) => void;
};

/**
 * A line that is cut with an ellipsis when it doesn't fit. Its direction comes
 * from its own text (`dir="auto"`), so an English address in the Arabic UI is
 * cut at its end, not its start; the flex wrapper keeps it at the inline-start.
 */
function Clip({
    children,
    title,
    className,
}: {
    children: ReactNode;
    title?: string;
    className?: string;
}) {
    return (
        <div className="flex">
            <span
                dir="auto"
                title={title}
                className={cn('min-w-0 truncate', className)}
            >
                {children}
            </span>
        </div>
    );
}

/**
 * One delivery: who, where, what, and what to collect. The team can reorder
 * or move it to another day (drag handle with a mouse, arrows on touch
 * screens, menu for the keyboard), reschedule, add a note, mark it delivered
 * or postpone it.
 *
 * The compact version (the strip's narrow columns) keeps every line to one row:
 * header (handle, place, number, menu), badges below it, name, phone, area with
 * the address and floor muted under it, goods one per line, and the amount to
 * collect on a row of its own. Long text is cut with an ellipsis and its full
 * text is the tooltip.
 */
export function DeliveryCard({
    delivery,
    day,
    place,
    isFirst,
    isLast,
    compact = false,
    dropEdge = null,
    dragging = false,
    onMove,
    onAction,
    onDragStart,
}: DeliveryCardProps) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const canEdit = can('deliveries.update');
    const owed =
        delivery.remaining === undefined ? null : toCents(delivery.remaining);
    const place_ = t('deliveries.stop', { number: place });
    const addressLine = [
        delivery.address,
        delivery.floor ? `${t('fields.floor')} ${delivery.floor}` : null,
    ]
        .filter(Boolean)
        .join(' · ');

    const warehouseBadge = delivery.in_warehouse ? (
        <StatusBadge
            variant="success"
            className="px-2 py-0 text-[0.6875rem] whitespace-nowrap"
        >
            {t('warehouse.in_warehouse')}
        </StatusBadge>
    ) : null;

    // Touch screens move a card with these (there is no handle to drag).
    const moveButtons = canEdit ? (
        <>
            <Button
                variant="outline"
                size="icon-sm"
                disabled={isFirst}
                onClick={() => onMove(-1)}
                aria-label={t('deliveries.move_up')}
                className="hidden pointer-coarse:inline-flex"
            >
                <ArrowUp aria-hidden="true" />
            </Button>
            <Button
                variant="outline"
                size="icon-sm"
                disabled={isLast}
                onClick={() => onMove(1)}
                aria-label={t('deliveries.move_down')}
                className="hidden pointer-coarse:inline-flex"
            >
                <ArrowDown aria-hidden="true" />
            </Button>
        </>
    ) : null;

    return (
        <article
            data-delivery-id={delivery.id}
            data-delivery-date={day}
            aria-label={`${place_} · #${delivery.number} ${delivery.customer_name}`}
            className={cn(
                'relative space-y-3 rounded-xl border bg-card p-3.5 shadow-soft transition-[opacity,box-shadow] duration-150 sm:p-4',
                compact && 'min-w-0 space-y-2 p-2.5 sm:p-2.5',
                dragging && 'opacity-40',
                dropEdge === 'before' &&
                    'before:absolute before:inset-x-3 before:-top-[5px] before:h-[3px] before:rounded-full before:bg-primary',
                dropEdge === 'after' &&
                    'after:absolute after:inset-x-3 after:-bottom-[5px] after:h-[3px] after:rounded-full after:bg-primary',
            )}
        >
            <div
                className={cn('flex items-center', compact ? 'gap-1' : 'gap-2')}
            >
                {canEdit && (
                    <button
                        type="button"
                        onPointerDown={onDragStart}
                        aria-label={t('deliveries.drag')}
                        title={t('deliveries.drag')}
                        className={cn(
                            '-ms-1 hidden shrink-0 cursor-grab touch-none items-center justify-center rounded-md text-muted-foreground outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/45 active:cursor-grabbing pointer-fine:inline-flex',
                            compact ? 'size-7' : 'size-8',
                        )}
                    >
                        <GripVertical aria-hidden="true" className="size-4" />
                    </button>
                )}
                <span
                    title={place_}
                    className={cn(
                        'flex shrink-0 items-center justify-center rounded-full bg-caramel-soft text-xs font-semibold text-caramel-ink tabular',
                        compact ? 'size-6' : 'size-7',
                    )}
                >
                    {place}
                </span>
                {can('preforms.view') ? (
                    <Link
                        href={show(delivery.id)}
                        className="touch-hitbox font-semibold text-caramel-ink tabular underline-offset-4 hover:underline"
                    >
                        #{delivery.number}
                    </Link>
                ) : (
                    <span className="font-semibold tabular">
                        #{delivery.number}
                    </span>
                )}
                {!compact && warehouseBadge}

                {canEdit && (
                    <div className="ms-auto flex items-center gap-0.5">
                        {!compact && moveButtons}
                        <DropdownMenu modal={false}>
                            <DropdownMenuTrigger asChild>
                                <Button variant="ghost" size="icon-sm">
                                    <MoreHorizontal aria-hidden="true" />
                                    <span className="sr-only">
                                        {t('deliveries.actions_for', {
                                            number: `#${delivery.number}`,
                                        })}
                                    </span>
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent
                                align="end"
                                className="min-w-52"
                            >
                                <DropdownMenuItem
                                    onSelect={() => onAction('reschedule')}
                                >
                                    <Clock aria-hidden="true" />
                                    {t('deliveries.reschedule')}
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    onSelect={() => onAction('note')}
                                >
                                    <NotebookPen aria-hidden="true" />
                                    {delivery.note
                                        ? t('deliveries.edit_note')
                                        : t('deliveries.add_note')}
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    disabled={isFirst}
                                    onSelect={() => onMove(-1)}
                                >
                                    <ArrowUp aria-hidden="true" />
                                    {t('deliveries.move_up')}
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    disabled={isLast}
                                    onSelect={() => onMove(1)}
                                >
                                    <ArrowDown aria-hidden="true" />
                                    {t('deliveries.move_down')}
                                </DropdownMenuItem>
                                <DropdownMenuSeparator />
                                <DropdownMenuItem
                                    onSelect={() => onAction('delivered')}
                                >
                                    <Check aria-hidden="true" />
                                    {t('deliveries.mark_delivered')}
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    onSelect={() => onAction('postpone')}
                                >
                                    <Pause aria-hidden="true" />
                                    {t('deliveries.postpone')}
                                </DropdownMenuItem>
                                {can('preforms.view') && (
                                    <>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem asChild>
                                            <Link href={show(delivery.id)}>
                                                <ExternalLink aria-hidden="true" />
                                                {t('deliveries.open_preform')}
                                            </Link>
                                        </DropdownMenuItem>
                                    </>
                                )}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                )}
            </div>

            {compact && (warehouseBadge || moveButtons) && (
                <div className="flex flex-wrap items-center gap-1">
                    {warehouseBadge}
                    {moveButtons && (
                        <span className="ms-auto hidden gap-0.5 pointer-coarse:flex">
                            {moveButtons}
                        </span>
                    )}
                </div>
            )}

            <div
                className={cn('min-w-0', compact ? 'space-y-0.5' : 'space-y-1')}
            >
                {compact ? (
                    <Clip
                        title={delivery.customer_name}
                        className="font-semibold"
                    >
                        {delivery.customer_name}
                    </Clip>
                ) : (
                    <p className="font-semibold">
                        <bdi>{delivery.customer_name}</bdi>
                    </p>
                )}
                {delivery.phone && (
                    <PhoneLink phone={delivery.phone} actions={!compact} />
                )}
                {compact ? (
                    <>
                        <Clip
                            title={delivery.area}
                            className="text-sm font-medium"
                        >
                            {delivery.area}
                        </Clip>
                        {addressLine && (
                            <Clip
                                title={addressLine}
                                className="text-xs text-muted-foreground"
                            >
                                {addressLine}
                            </Clip>
                        )}
                    </>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        <bdi className="font-medium text-foreground">
                            {delivery.area}
                        </bdi>
                        {delivery.address && (
                            <>
                                {' · '}
                                <bdi>{delivery.address}</bdi>
                            </>
                        )}
                        {delivery.floor && (
                            <>
                                {' · '}
                                {t('fields.floor')} <bdi>{delivery.floor}</bdi>
                            </>
                        )}
                    </p>
                )}
            </div>

            <LineSummaryList lines={delivery.lines} compact={compact} />

            {owed !== null && (
                <div
                    className={cn(
                        'flex items-center justify-between text-sm',
                        compact ? 'flex-wrap gap-x-2 gap-y-1' : 'gap-2',
                    )}
                >
                    <span className="whitespace-nowrap text-muted-foreground">
                        {t('deliveries.to_collect')}
                    </span>
                    {owed > 0 ? (
                        <Money
                            amount={delivery.remaining}
                            className="rounded-md bg-warning-soft px-1.5 py-0.5 font-semibold whitespace-nowrap text-warning"
                        />
                    ) : (
                        <StatusBadge
                            variant="success"
                            className="whitespace-nowrap"
                        >
                            {t('deliveries.paid_in_full')}
                        </StatusBadge>
                    )}
                </div>
            )}

            {delivery.note ? (
                <p
                    title={compact ? delivery.note : undefined}
                    className="flex items-start gap-2 rounded-lg bg-muted px-2.5 py-2 text-sm whitespace-pre-line"
                >
                    <StickyNote
                        aria-hidden="true"
                        className="mt-0.5 size-4 shrink-0 text-caramel-ink"
                    />
                    <span className={cn('min-w-0', compact && 'line-clamp-3')}>
                        <bdi>{delivery.note}</bdi>
                    </span>
                </p>
            ) : (
                canEdit && (
                    <Button
                        variant="ghost"
                        size="sm"
                        className="-ms-2 text-muted-foreground"
                        onClick={() => onAction('note')}
                    >
                        <NotebookPen aria-hidden="true" />
                        {t('deliveries.add_note')}
                    </Button>
                )
            )}
        </article>
    );
}
