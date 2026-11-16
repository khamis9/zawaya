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
    /** Narrow version for the week's columns. */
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
 * One delivery: who, where, what, and what to collect. The team can reorder
 * or move it to another day (drag handle with a mouse, arrows on touch
 * screens, menu for the keyboard), reschedule, add a note, mark it delivered
 * or postpone it.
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

    return (
        <article
            data-delivery-id={delivery.id}
            data-delivery-date={day}
            aria-label={`${place_} · #${delivery.number} ${delivery.customer_name}`}
            className={cn(
                'relative space-y-3 rounded-xl border bg-card p-3.5 shadow-soft transition-[opacity,box-shadow] duration-150 sm:p-4',
                compact && 'space-y-2 p-3 sm:p-3',
                dragging && 'opacity-40',
                dropEdge === 'before' &&
                    'before:absolute before:inset-x-3 before:-top-[5px] before:h-[3px] before:rounded-full before:bg-primary',
                dropEdge === 'after' &&
                    'after:absolute after:inset-x-3 after:-bottom-[5px] after:h-[3px] after:rounded-full after:bg-primary',
            )}
        >
            <div className="flex items-center gap-2">
                {canEdit && (
                    <button
                        type="button"
                        onPointerDown={onDragStart}
                        aria-label={t('deliveries.drag')}
                        title={t('deliveries.drag')}
                        className="-ms-1 hidden size-8 shrink-0 cursor-grab touch-none items-center justify-center rounded-md text-muted-foreground outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/45 active:cursor-grabbing pointer-fine:inline-flex"
                    >
                        <GripVertical aria-hidden="true" className="size-4" />
                    </button>
                )}
                <span
                    title={place_}
                    className="flex size-7 shrink-0 items-center justify-center rounded-full bg-caramel-soft text-xs font-semibold text-caramel-ink tabular"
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
                {delivery.in_warehouse && (
                    <StatusBadge
                        variant="success"
                        className="px-2 py-0 text-[0.6875rem]"
                    >
                        {t('warehouse.in_warehouse')}
                    </StatusBadge>
                )}

                {canEdit && (
                    <div className="ms-auto flex items-center gap-0.5">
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

            <div className="space-y-1">
                <p className="font-semibold">
                    <bdi>{delivery.customer_name}</bdi>
                </p>
                {delivery.phone && (
                    <PhoneLink phone={delivery.phone} actions={!compact} />
                )}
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
            </div>

            <LineSummaryList lines={delivery.lines} />

            {owed !== null && (
                <div className="flex items-center justify-between gap-2 text-sm">
                    <span className="text-muted-foreground">
                        {t('deliveries.to_collect')}
                    </span>
                    {owed > 0 ? (
                        <Money
                            amount={delivery.remaining}
                            className="rounded-md bg-warning-soft px-1.5 py-0.5 font-semibold text-warning"
                        />
                    ) : (
                        <StatusBadge variant="success">
                            {t('deliveries.paid_in_full')}
                        </StatusBadge>
                    )}
                </div>
            )}

            {delivery.note ? (
                <p className="flex items-start gap-2 rounded-lg bg-muted px-2.5 py-2 text-sm whitespace-pre-line">
                    <StickyNote
                        aria-hidden="true"
                        className="mt-0.5 size-4 shrink-0 text-caramel-ink"
                    />
                    <bdi>{delivery.note}</bdi>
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
