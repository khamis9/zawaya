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
import type { PointerEvent as ReactPointerEvent, ReactNode } from 'react';
import { Money } from '@/components/money';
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

/**
 * The pieces a delivery is made of, shared by the strip's narrow card and the
 * day view's route row.
 */

/**
 * A line that is cut with an ellipsis when it doesn't fit. Its direction comes
 * from its own text (`dir="auto"`), so an English address in the Arabic UI is
 * cut at its end, not its start; the flex wrapper keeps it at the inline-start.
 */
export function Clip({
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

export function WarehouseBadge({ delivery }: { delivery: Delivery }) {
    const { t } = useTranslation();

    const progress = delivery.warehouse_progress;

    return progress.state === null ? null : (
        <StatusBadge
            variant={
                progress.state === 'ready'
                    ? 'success'
                    : progress.state === 'partly'
                      ? 'warning'
                      : 'neutral'
            }
            className="px-2 py-0 text-[0.6875rem] whitespace-nowrap"
        >
            {t(`warehouse.progress.${progress.state}`, {
                complete: progress.complete,
                total: progress.total,
            })}
        </StatusBadge>
    );
}

/** The delivery's place in the day's route, in a caramel disc. */
export function PlaceBadge({
    place,
    className,
}: {
    place: number;
    className?: string;
}) {
    const { t } = useTranslation();
    const label = t('deliveries.stop', { number: place });

    return (
        <span
            title={label}
            className={cn(
                'flex shrink-0 items-center justify-center rounded-full bg-caramel-soft text-xs font-semibold text-caramel-ink tabular',
                className ?? 'size-6',
            )}
        >
            {place}
        </span>
    );
}

/** `#16`, a link to the preform for people who may open it. */
export function PreformNumber({ delivery }: { delivery: Delivery }) {
    const { can } = useAuth();

    return can('preforms.view') ? (
        <Link
            href={show(delivery.id)}
            className="touch-hitbox font-semibold text-caramel-ink tabular underline-offset-4 hover:underline"
        >
            #{delivery.number}
        </Link>
    ) : (
        <span className="font-semibold tabular">#{delivery.number}</span>
    );
}

/** The mouse's way to move a card (touch screens use the arrows). */
export function DragHandle({
    onPointerDown,
    className,
}: {
    onPointerDown: (event: ReactPointerEvent<HTMLElement>) => void;
    className?: string;
}) {
    const { t } = useTranslation();
    const { can } = useAuth();

    if (!can('deliveries.update')) {
        return null;
    }

    return (
        <button
            type="button"
            onPointerDown={onPointerDown}
            aria-label={t('deliveries.drag')}
            title={t('deliveries.drag')}
            className={cn(
                'hidden shrink-0 cursor-grab touch-none items-center justify-center rounded-md text-muted-foreground outline-none hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/45 active:cursor-grabbing pointer-fine:inline-flex',
                className ?? 'size-7',
            )}
        >
            <GripVertical aria-hidden="true" className="size-4" />
        </button>
    );
}

/** Up and down arrows, shown on touch screens only (there is no handle to drag). */
export function MoveButtons({
    isFirst,
    isLast,
    onMove,
}: {
    isFirst: boolean;
    isLast: boolean;
    onMove: (direction: -1 | 1) => void;
}) {
    const { t } = useTranslation();
    const { can } = useAuth();

    if (!can('deliveries.update')) {
        return null;
    }

    return (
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
    );
}

/** Reschedule, note, move, delivered, postpone, open: the keyboard's way in too. */
export function ActionsMenu({
    delivery,
    isFirst,
    isLast,
    onMove,
    onAction,
}: {
    delivery: Delivery;
    isFirst: boolean;
    isLast: boolean;
    onMove: (direction: -1 | 1) => void;
    onAction: (kind: DeliveryDialogKind) => void;
}) {
    const { t } = useTranslation();
    const { can } = useAuth();

    if (!can('deliveries.update')) {
        return null;
    }

    return (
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
            <DropdownMenuContent align="end" className="min-w-52">
                <DropdownMenuItem onSelect={() => onAction('reschedule')}>
                    <Clock aria-hidden="true" />
                    {t('deliveries.reschedule')}
                </DropdownMenuItem>
                <DropdownMenuItem onSelect={() => onAction('note')}>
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
                <DropdownMenuItem disabled={isLast} onSelect={() => onMove(1)}>
                    <ArrowDown aria-hidden="true" />
                    {t('deliveries.move_down')}
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem onSelect={() => onAction('delivered')}>
                    <Check aria-hidden="true" />
                    {t('deliveries.mark_delivered')}
                </DropdownMenuItem>
                <DropdownMenuItem onSelect={() => onAction('postpone')}>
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
    );
}

/**
 * What to collect on delivery: the amount, or "paid in full". Nothing for
 * people who may not see money (the server doesn't send it to them).
 */
export function AmountDue({
    delivery,
    className,
}: {
    delivery: Delivery;
    className?: string;
}) {
    const { t } = useTranslation();
    const owed =
        delivery.remaining === undefined ? null : toCents(delivery.remaining);

    if (owed === null) {
        return null;
    }

    return (
        <div
            className={cn(
                'flex items-center justify-between gap-x-2 gap-y-1 text-sm',
                className,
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
                <StatusBadge variant="success" className="whitespace-nowrap">
                    {t('deliveries.paid_in_full')}
                </StatusBadge>
            )}
        </div>
    );
}

/** The note on the delivery, or a button to add one. */
export function DeliveryNote({
    delivery,
    clamp = false,
    onAction,
}: {
    delivery: Delivery;
    /** Cut a long note to three lines (narrow cards); its full text is the tooltip. */
    clamp?: boolean;
    onAction: (kind: DeliveryDialogKind) => void;
}) {
    const { t } = useTranslation();
    const { can } = useAuth();

    if (delivery.note) {
        return (
            <p
                title={clamp ? delivery.note : undefined}
                className="flex items-start gap-2 rounded-lg bg-muted px-2.5 py-2 text-sm whitespace-pre-line"
            >
                <StickyNote
                    aria-hidden="true"
                    className="mt-0.5 size-4 shrink-0 text-caramel-ink"
                />
                <span className={cn('min-w-0', clamp && 'line-clamp-3')}>
                    <bdi>{delivery.note}</bdi>
                </span>
            </p>
        );
    }

    return can('deliveries.update') ? (
        <Button
            variant="ghost"
            size="sm"
            className="text-muted-foreground"
            onClick={() => onAction('note')}
        >
            <NotebookPen aria-hidden="true" />
            {t('deliveries.add_note')}
        </Button>
    ) : null;
}
