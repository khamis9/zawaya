import { router } from '@inertiajs/react';
import { PackageCheck, Truck, Warehouse } from 'lucide-react';
import { useId, useState } from 'react';
import * as z from 'zod';
import { DateField } from '@/components/form/date-field';
import { TextareaField } from '@/components/form/form-fields';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { UndoIcon } from '@/components/undo-icon';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { todayIsoDate } from '@/lib/format';
import { pastIsoDate } from '@/lib/zod';
import {
    change as changeProduction,
    undo as undoProduction,
} from '@/routes/warehouse/production-orders';
import {
    change as changeSupplier,
    undo as undoSupplier,
} from '@/routes/warehouse/supplier-orders';
import type { WarehouseState } from '@/types';

export type WarehouseAction = 'arrive' | 'deliver' | 'deliver-directly';

export type WarehouseOrderKind = 'production' | 'supplier';

/** The order a warehouse dialog or button works on. */
export type WarehouseTarget = {
    kind: WarehouseOrderKind;
    id: number;
    state: WarehouseState;
    /** yyyy-MM-dd: a delivery can't be dated before it. */
    arrived_on: string | null;
};

/** What can be done next from a state. */
export function nextActions(state: WarehouseState): WarehouseAction[] {
    if (state === 'waiting') {
        return ['arrive', 'deliver-directly'];
    }

    return state === 'arrived' ? ['deliver'] : [];
}

const actionIcons = {
    arrive: Warehouse,
    deliver: PackageCheck,
    'deliver-directly': Truck,
} as const;

const actionKeys = {
    arrive: 'warehouse.actions.arrive',
    deliver: 'warehouse.actions.deliver',
    'deliver-directly': 'warehouse.actions.deliver_directly',
} as const;

const undoKeys: Record<Exclude<WarehouseState, 'waiting'>, string> = {
    arrived: 'warehouse.actions.undo_arrived',
    delivered: 'warehouse.actions.undo_delivered',
    delivered_directly: 'warehouse.actions.undo_direct',
};

export function actionLabelKey(action: WarehouseAction) {
    return actionKeys[action];
}

export function ActionIcon({ action }: { action: WarehouseAction }) {
    const Icon = actionIcons[action];

    return <Icon aria-hidden="true" />;
}

/** One step back, with no questions asked: the toast of every change offers it too. */
export function undoWarehouseState(target: WarehouseTarget) {
    const route = target.kind === 'production' ? undoProduction : undoSupplier;

    router.delete(route.url(target.id), { preserveScroll: true });
}

export function undoLabelKey(state: WarehouseState) {
    return state === 'waiting' ? null : undoKeys[state];
}

/**
 * The buttons at the top of an order's page: what can happen next, and Undo
 * for the last step.
 */
export function WarehouseStateActions({
    target,
    className,
}: {
    target: WarehouseTarget;
    className?: string;
}) {
    const { t } = useTranslation();
    const [action, setAction] = useState<WarehouseAction | null>(null);
    const undoKey = undoLabelKey(target.state);

    return (
        <>
            {nextActions(target.state).map((next) => (
                <Button
                    key={next}
                    variant={next === 'arrive' ? 'default' : 'outline'}
                    className={className}
                    onClick={() => setAction(next)}
                >
                    <ActionIcon action={next} />
                    {t(actionKeys[next])}
                </Button>
            ))}
            {undoKey !== null && (
                <Button
                    variant="outline"
                    className={className}
                    onClick={() => undoWarehouseState(target)}
                >
                    <UndoIcon aria-hidden="true" />
                    {t(undoKey as 'warehouse.actions.undo_arrived')}
                </Button>
            )}
            <WarehouseStateDialog
                target={action === null ? null : target}
                action={action ?? 'arrive'}
                onClose={() => setAction(null)}
            />
        </>
    );
}

/**
 * The date (today by default, any past day, never the future) and an optional
 * note for arrived, delivered or delivered directly.
 */
export function WarehouseStateDialog({
    target,
    action,
    onClose,
}: {
    /** The order to change; null closes the dialog. */
    target: WarehouseTarget | null;
    action: WarehouseAction;
    onClose: () => void;
}) {
    const { t } = useTranslation();

    return (
        <Dialog
            open={target !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent>
                {target && (
                    <>
                        <DialogHeader>
                            <DialogTitle>{t(actionKeys[action])}</DialogTitle>
                            <DialogDescription>
                                {t(
                                    `warehouse.dialog.${action === 'deliver-directly' ? 'deliver_directly' : action}`,
                                )}
                            </DialogDescription>
                        </DialogHeader>
                        <StateForm
                            key={`${target.kind}-${target.id}-${action}`}
                            target={target}
                            action={action}
                            onDone={onClose}
                        />
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}

function StateForm({
    target,
    action,
    onDone,
}: {
    target: WarehouseTarget;
    action: WarehouseAction;
    onDone: () => void;
}) {
    const { t } = useTranslation();
    const formId = useId();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({
        schema: z.object({
            date: pastIsoDate(t('zod.date_future')),
            note: z.string().trim().max(2000),
        }),
        defaultValues: { date: todayIsoDate(), note: '' },
    });
    const route =
        target.kind === 'production' ? changeProduction : changeSupplier;

    const submit = form.handleSubmit((data) =>
        router.post(
            route.url({ order: target.id, action }),
            { date: data.date, note: data.note || null },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSubmitting(true),
                onFinish: () => setSubmitting(false),
                onSuccess: () => onDone(),
                onError: (errors) =>
                    form.setServerErrors({
                        ...errors,
                        // A supplier order names its own date fields.
                        date:
                            errors.date ??
                            errors.received_on ??
                            errors.delivered_on,
                    }),
            },
        ),
    );

    return (
        <>
            <form
                id={formId}
                onSubmit={submit}
                noValidate
                className="grid gap-4"
            >
                <DateField
                    control={form.control}
                    name="date"
                    label={t('fields.date')}
                    min={
                        action === 'deliver'
                            ? (target.arrived_on ?? undefined)
                            : undefined
                    }
                    max={todayIsoDate()}
                    required
                />
                <TextareaField
                    control={form.control}
                    name="note"
                    label={t('fields.notes')}
                    description={t('warehouse.note_hint')}
                    dir="auto"
                    rows={3}
                />
            </form>
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    disabled={submitting}
                    onClick={onDone}
                >
                    {t('common.cancel')}
                </Button>
                <Button type="submit" form={formId} disabled={submitting}>
                    {submitting && <Spinner />}
                    {t(actionKeys[action])}
                </Button>
            </DialogFooter>
        </>
    );
}
