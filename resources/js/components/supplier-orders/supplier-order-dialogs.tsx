import { router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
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
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { todayIsoDate } from '@/lib/format';
import { pastIsoDate } from '@/lib/zod';
import { cancel, received } from '@/routes/supplier-orders';
import type { SupplierOrder } from '@/types';

function OrderDialog({
    open,
    onClose,
    children,
}: {
    open: boolean;
    onClose: () => void;
    children: ReactNode;
}) {
    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto">
                {open && children}
            </DialogContent>
        </Dialog>
    );
}

function Footer({
    submitting,
    onClose,
    label,
    destructive = false,
}: {
    submitting: boolean;
    onClose: () => void;
    label: string;
    destructive?: boolean;
}) {
    const { t } = useTranslation();

    return (
        <DialogFooter>
            <Button
                type="button"
                variant="outline"
                disabled={submitting}
                onClick={onClose}
            >
                {t('common.cancel')}
            </Button>
            <Button
                type="submit"
                variant={destructive ? 'destructive' : 'default'}
                disabled={submitting}
            >
                {submitting && <Spinner />}
                {label}
            </Button>
        </DialogFooter>
    );
}

/** The goods arrived: choose the date they came. */
export function ReceiveOrderDialog({
    order,
    open,
    onClose,
}: {
    order: SupplierOrder;
    open: boolean;
    onClose: () => void;
}) {
    return (
        <OrderDialog open={open} onClose={onClose}>
            <ReceiveForm order={order} onClose={onClose} />
        </OrderDialog>
    );
}

function ReceiveForm({
    order,
    onClose,
}: {
    order: SupplierOrder;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({
        schema: z.object({ received_on: pastIsoDate(t('zod.date_future')) }),
        defaultValues: { received_on: todayIsoDate() },
    });

    const submit = form.handleSubmit((data) => {
        router.post(received.url(order.id), data, {
            preserveScroll: true,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
            onSuccess: onClose,
            onError: form.setServerErrors,
        });
    });

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <DialogHeader>
                <DialogTitle>
                    {t('supplier_orders.receive_title', {
                        number: order.number,
                    })}
                </DialogTitle>
                <DialogDescription>
                    {t('supplier_orders.receive_hint')}
                </DialogDescription>
            </DialogHeader>
            <DateField
                control={form.control}
                name="received_on"
                label={t('fields.received_on')}
                min={order.ordered_on}
                max={todayIsoDate()}
                required
            />
            <Footer
                submitting={submitting}
                onClose={onClose}
                label={t('supplier_orders.mark_received')}
            />
        </form>
    );
}

/** Cancel an order for good; the reason stays on record. */
export function CancelOrderDialog({
    order,
    open,
    onClose,
}: {
    order: SupplierOrder;
    open: boolean;
    onClose: () => void;
}) {
    return (
        <OrderDialog open={open} onClose={onClose}>
            <CancelForm order={order} onClose={onClose} />
        </OrderDialog>
    );
}

function CancelForm({
    order,
    onClose,
}: {
    order: SupplierOrder;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({
        schema: z.object({ reason: z.string().trim().min(1).max(2000) }),
        defaultValues: { reason: '' },
    });

    const submit = form.handleSubmit((data) => {
        router.post(cancel.url(order.id), data, {
            preserveScroll: true,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
            onSuccess: onClose,
            onError: form.setServerErrors,
        });
    });

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <DialogHeader>
                <DialogTitle>
                    {t('supplier_orders.cancel_title', {
                        number: order.number,
                    })}
                </DialogTitle>
                <DialogDescription>
                    {t('supplier_orders.cancel_description')}
                </DialogDescription>
            </DialogHeader>
            <TextareaField
                control={form.control}
                name="reason"
                label={t('fields.cancel_reason')}
                required
                dir="auto"
                rows={3}
            />
            <Footer
                submitting={submitting}
                onClose={onClose}
                label={t('supplier_orders.cancel_order')}
                destructive
            />
        </form>
    );
}
