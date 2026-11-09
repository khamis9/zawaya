import { router } from '@inertiajs/react';
import { useState } from 'react';
import * as z from 'zod';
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
import { cancel } from '@/routes/production-orders';
import type { ProductionOrder } from '@/types';

/**
 * Cancel an order the factory already has. A reason is required.
 */
export function ProductionOrderCancelDialog({
    order,
    open,
    onClose,
}: {
    order: ProductionOrder;
    open: boolean;
    onClose: () => void;
}) {
    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent>
                {open && <CancelForm order={order} onClose={onClose} />}
            </DialogContent>
        </Dialog>
    );
}

function CancelForm({
    order,
    onClose,
}: {
    order: ProductionOrder;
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
                    {t('production_orders.cancel_title', {
                        name: order.model_name,
                    })}
                </DialogTitle>
                <DialogDescription>
                    {t('production_orders.cancel_description')}
                </DialogDescription>
            </DialogHeader>
            <TextareaField
                control={form.control}
                name="reason"
                label={t('preforms.cancellation.reason')}
                dir="auto"
                rows={3}
                required
            />
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    disabled={submitting}
                    onClick={onClose}
                >
                    {t('common.back')}
                </Button>
                <Button
                    type="submit"
                    variant="destructive"
                    disabled={submitting}
                >
                    {submitting && <Spinner />}
                    {t('production_orders.cancel_confirm')}
                </Button>
            </DialogFooter>
        </form>
    );
}
