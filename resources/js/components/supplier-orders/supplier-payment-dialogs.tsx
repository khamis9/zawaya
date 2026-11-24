import { router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { useWatch } from 'react-hook-form';
import * as z from 'zod';
import { DateField } from '@/components/form/date-field';
import {
    CheckboxField,
    ChoiceField,
    MoneyField,
    TextareaField,
    TextField,
} from '@/components/form/form-fields';
import { Money } from '@/components/money';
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
import { useAuthenticatedUser } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { formatMoney, todayIsoDate } from '@/lib/format';
import { toCents } from '@/lib/preforms';
import { moneyString, pastIsoDate } from '@/lib/zod';
import {
    store as storeRoute,
    voidMethod as voidRoute,
} from '@/routes/supplier-payments';
import type { SupplierPayment } from '@/types';

const METHODS = ['cash', 'whish', 'other'] as const;

function PaymentDialog({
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
}: {
    submitting: boolean;
    onClose: () => void;
    label: string;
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
            <Button type="submit" disabled={submitting}>
                {submitting && <Spinner />}
                {label}
            </Button>
        </DialogFooter>
    );
}

/**
 * Pay a supplier. More than what we owe is refused unless "Advance payment"
 * is ticked; the server decides under a lock, this is the quick answer.
 */
export function RecordSupplierPaymentDialog({
    supplierId,
    balance,
    open,
    onClose,
}: {
    supplierId: number;
    /** What we owe the supplier now. */
    balance: string;
    open: boolean;
    onClose: () => void;
}) {
    return (
        <PaymentDialog open={open} onClose={onClose}>
            <RecordForm
                supplierId={supplierId}
                balance={balance}
                onClose={onClose}
            />
        </PaymentDialog>
    );
}

function RecordForm({
    supplierId,
    balance,
    onClose,
}: {
    supplierId: number;
    balance: string;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const user = useAuthenticatedUser();
    const [submitting, setSubmitting] = useState(false);
    const owed = Math.max(0, toCents(balance));

    const form = useZodForm({
        schema: z
            .object({
                amount: moneyString(t('zod.money'), { required: true }).refine(
                    (value) => toCents(value) > 0,
                    { error: t('supplier_orders.errors.amount_required') },
                ),
                method: z.enum(METHODS),
                method_note: z.string().trim().max(200),
                paid_on: pastIsoDate(t('zod.date_future')),
                note: z.string().trim().max(2000),
                is_advance: z.boolean(),
            })
            .superRefine((data, context) => {
                if (data.method === 'other' && data.method_note === '') {
                    context.addIssue({
                        code: 'custom',
                        path: ['method_note'],
                        message: t(
                            'supplier_orders.errors.method_note_required',
                        ),
                    });
                }

                if (!data.is_advance && toCents(data.amount) > owed) {
                    context.addIssue({
                        code: 'custom',
                        path: ['amount'],
                        message:
                            owed > 0
                                ? t(
                                      'supplier_orders.errors.more_than_balance',
                                      {
                                          amount: formatMoney(balance),
                                      },
                                  )
                                : t('supplier_orders.errors.nothing_owed'),
                    });
                }
            }),
        defaultValues: {
            amount: '',
            method: 'cash',
            method_note: '',
            paid_on: todayIsoDate(),
            note: '',
            is_advance: false,
        },
    });

    const method = useWatch({ control: form.control, name: 'method' });

    const submit = form.handleSubmit((data) => {
        router.post(
            storeRoute.url(supplierId),
            {
                amount: data.amount,
                method: data.method,
                method_note: data.method === 'other' ? data.method_note : null,
                paid_on: data.paid_on,
                note: data.note || null,
                is_advance: data.is_advance,
            },
            {
                preserveScroll: true,
                onStart: () => setSubmitting(true),
                onFinish: () => setSubmitting(false),
                onSuccess: onClose,
                onError: form.setServerErrors,
            },
        );
    });

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <DialogHeader>
                <DialogTitle>{t('supplier_orders.pay_supplier')}</DialogTitle>
                <DialogDescription>
                    {t('supplier_orders.pay_hint')}
                </DialogDescription>
            </DialogHeader>
            <p className="flex justify-between gap-3 rounded-lg bg-muted px-3 py-2 text-sm">
                <span className="text-muted-foreground">
                    {t('supplier_orders.we_owe')}
                </span>
                <Money amount={balance} className="font-semibold" />
            </p>
            <MoneyField
                control={form.control}
                name="amount"
                label={t('fields.amount')}
                required
            />
            <ChoiceField
                control={form.control}
                name="method"
                label={t('fields.payment_method')}
                required
                options={METHODS.map((value) => ({
                    value,
                    label: t(`supplier_orders.methods.${value}`),
                }))}
            />
            {method === 'other' && (
                <TextField
                    control={form.control}
                    name="method_note"
                    label={t('fields.method_note')}
                    dir="auto"
                    autoComplete="off"
                    required
                />
            )}
            <DateField
                control={form.control}
                name="paid_on"
                label={t('fields.date')}
                max={todayIsoDate()}
                required
            />
            <TextareaField
                control={form.control}
                name="note"
                label={`${t('fields.notes')} (${t('common.optional')})`}
                dir="auto"
                rows={2}
            />
            <CheckboxField
                control={form.control}
                name="is_advance"
                label={t('fields.advance_payment')}
                description={t('supplier_orders.advance_hint')}
            />
            <p className="text-sm text-muted-foreground">
                {t('supplier_orders.paid_by_you', { name: user.name })}
            </p>
            <Footer
                submitting={submitting}
                onClose={onClose}
                label={t('supplier_orders.record_payment')}
            />
        </form>
    );
}

/**
 * Correct a mistake: the payment stays on record, struck through, and the
 * balance goes back up.
 */
export function VoidSupplierPaymentDialog({
    payment,
    onClose,
}: {
    payment: SupplierPayment | null;
    onClose: () => void;
}) {
    return (
        <PaymentDialog open={payment !== null} onClose={onClose}>
            {payment && <VoidForm payment={payment} onClose={onClose} />}
        </PaymentDialog>
    );
}

function VoidForm({
    payment,
    onClose,
}: {
    payment: SupplierPayment;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({
        schema: z.object({ reason: z.string().trim().min(1).max(2000) }),
        defaultValues: { reason: '' },
    });

    const submit = form.handleSubmit((data) => {
        router.post(voidRoute.url(payment.id), data, {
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
                    {t('supplier_orders.void_title', {
                        amount: formatMoney(payment.amount),
                    })}
                </DialogTitle>
                <DialogDescription>
                    {t('supplier_orders.void_hint')}
                </DialogDescription>
            </DialogHeader>
            <TextareaField
                control={form.control}
                name="reason"
                label={t('payments.fields.void_reason')}
                required
                dir="auto"
                rows={3}
            />
            <Footer
                submitting={submitting}
                onClose={onClose}
                label={t('supplier_orders.void')}
            />
        </form>
    );
}
