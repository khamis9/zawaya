import { router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import * as z from 'zod';
import { DateField } from '@/components/form/date-field';
import {
    ChoiceField,
    MoneyField,
    SelectField,
    TextareaField,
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
import { optionalUpcomingIsoDate } from '@/lib/zod';
import { toCents } from '@/lib/preforms';
import { cn } from '@/lib/utils';
import {
    nextPayment as nextPaymentRoute,
    refund as refundRoute,
    store as storeRoute,
    transfer as transferRoute,
    voidMethod as voidRoute,
} from '@/routes/payments';
import type { Payment } from '@/types';
import {
    PAYMENT_METHODS,
    amountUpTo,
    beforeOrderMessage,
    methodOptions,
    paymentDate,
} from './payment-fields';
import type { DatedPreform } from './payment-fields';

/** A preform as the payment dialogs need it. */
export type PayablePreform = DatedPreform & {
    id: number;
    remaining: string;
};

/** A cancelled preform and the money it still holds. */
export type HoldingPreform = DatedPreform & {
    id: number;
    held: string;
};

export function PaymentDialog({
    open,
    onClose,
    className,
    children,
}: {
    open: boolean;
    onClose: () => void;
    className?: string;
    children: ReactNode;
}) {
    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent
                className={cn(
                    'max-h-[calc(100dvh-2rem)] overflow-y-auto',
                    className,
                )}
            >
                {open && children}
            </DialogContent>
        </Dialog>
    );
}

export function Footer({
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

export const visitOptions = (
    setSubmitting: (value: boolean) => void,
    onClose: () => void,
    onError: (errors: Record<string, string>) => void,
) => ({
    preserveScroll: true,
    onStart: () => setSubmitting(true),
    onFinish: () => setSubmitting(false),
    onSuccess: onClose,
    onError,
});

/**
 * Record money received on one of the customer's preforms. From the account
 * page the oldest preform with a balance is chosen; another can be picked.
 */
export function RecordPaymentDialog({
    open,
    onClose,
    preforms,
}: {
    open: boolean;
    onClose: () => void;
    /** Preforms that can take a payment, oldest first. */
    preforms: PayablePreform[];
}) {
    return (
        <PaymentDialog open={open} onClose={onClose}>
            <RecordPaymentForm preforms={preforms} onClose={onClose} />
        </PaymentDialog>
    );
}

function RecordPaymentForm({
    preforms,
    onClose,
}: {
    preforms: PayablePreform[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const user = useAuthenticatedUser();
    const [submitting, setSubmitting] = useState(false);
    const first =
        preforms.find((preform) => toCents(preform.remaining) > 0) ??
        preforms[0];
    const find = (id: string) =>
        preforms.find((preform) => String(preform.id) === id);
    const form = useZodForm({
        schema: z
            .object({
                preform_id: z.string().min(1),
                amount: amountUpTo(t, '9999999.99'),
                method: z.enum(PAYMENT_METHODS),
                paid_on: paymentDate(t),
                next_payment_on: optionalUpcomingIsoDate(t('zod.date_past')),
                note: z.string().trim().max(2000),
            })
            // At most what the chosen preform still owes, and not dated
            // before its order.
            .superRefine((data, context) => {
                const preform = find(data.preform_id);
                const remaining = preform?.remaining ?? '0';

                if (preform && data.paid_on < preform.order_date) {
                    context.addIssue({
                        code: 'custom',
                        path: ['paid_on'],
                        message: beforeOrderMessage(t, preform),
                    });
                }

                if (toCents(data.amount) > toCents(remaining)) {
                    context.addIssue({
                        code: 'custom',
                        path: ['amount'],
                        message: t('payments.errors.more_than', {
                            amount: formatMoney(remaining),
                        }),
                    });
                }
            }),
        defaultValues: {
            preform_id: String(first?.id ?? ''),
            amount: '',
            method: 'cash',
            paid_on: todayIsoDate(),
            next_payment_on: '',
            note: '',
        },
    });

    const chosen = find(form.watch('preform_id')) ?? first;

    const submit = form.handleSubmit((data) => {
        router.post(
            storeRoute.url(),
            {
                preform_id: Number(data.preform_id),
                amount: data.amount,
                method: data.method,
                paid_on: data.paid_on,
                next_payment_on: data.next_payment_on || null,
                note: data.note || null,
            },
            visitOptions(setSubmitting, onClose, form.setServerErrors),
        );
    });

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <DialogHeader>
                <DialogTitle>{t('payments.record')}</DialogTitle>
                <DialogDescription>
                    {t('payments.record_hint')}
                </DialogDescription>
            </DialogHeader>
            {preforms.length > 1 ? (
                <SelectField
                    control={form.control}
                    name="preform_id"
                    label={t('fields.preform')}
                    required
                    options={preforms.map((preform) => ({
                        value: String(preform.id),
                        label: t('payments.preform_option', {
                            number: `#${preform.number}`,
                            amount: formatMoney(preform.remaining),
                        }),
                    }))}
                />
            ) : (
                chosen && (
                    <p className="flex justify-between gap-3 rounded-lg bg-muted px-3 py-2 text-sm">
                        <span>
                            {t('preforms.singular')}{' '}
                            <span className="tabular">#{chosen.number}</span>
                        </span>
                        <span className="text-muted-foreground">
                            {t('fields.remaining')}{' '}
                            <Money
                                amount={chosen.remaining}
                                className="font-semibold text-foreground"
                            />
                        </span>
                    </p>
                )
            )}
            <MoneyField
                control={form.control}
                name="amount"
                label={t('fields.amount')}
                required
                description={
                    chosen &&
                    t('payments.remaining_hint', {
                        amount: formatMoney(chosen.remaining),
                    })
                }
            />
            <ChoiceField
                control={form.control}
                name="method"
                label={t('fields.payment_method')}
                required
                options={methodOptions(t)}
            />
            <DateField
                control={form.control}
                name="paid_on"
                label={t('fields.date')}
                min={chosen?.order_date}
                max={todayIsoDate()}
                required
            />
            <DateField
                control={form.control}
                name="next_payment_on"
                label={`${t('fields.next_payment_date')} (${t('common.optional')})`}
                min={todayIsoDate()}
            />
            <TextareaField
                control={form.control}
                name="note"
                label={`${t('fields.notes')} (${t('common.optional')})`}
                dir="auto"
                rows={2}
            />
            <p className="text-sm text-muted-foreground">
                {t('payments.received_by_you', { name: user.name })}
            </p>
            <Footer
                submitting={submitting}
                onClose={onClose}
                label={t('payments.record')}
            />
        </form>
    );
}

/** A preform and the date its next payment is expected. */
export type NextPaymentPreform = {
    id: number;
    number: number;
    /** yyyy-MM-dd */
    next_payment_on: string | null;
};

/** Set, change or clear the date the next payment on a preform is expected. */
export function NextPaymentDialog({
    preform,
    onClose,
}: {
    preform: NextPaymentPreform | null;
    onClose: () => void;
}) {
    return (
        <PaymentDialog open={preform !== null} onClose={onClose}>
            {preform && <NextPaymentForm preform={preform} onClose={onClose} />}
        </PaymentDialog>
    );
}

function NextPaymentForm({
    preform,
    onClose,
}: {
    preform: NextPaymentPreform;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({
        schema: z.object({
            next_payment_on: optionalUpcomingIsoDate(t('zod.date_past')),
        }),
        defaultValues: { next_payment_on: preform.next_payment_on ?? '' },
    });

    const submit = form.handleSubmit((data) => {
        router.put(
            nextPaymentRoute.url(preform.id),
            { next_payment_on: data.next_payment_on || null },
            visitOptions(setSubmitting, onClose, form.setServerErrors),
        );
    });

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <DialogHeader>
                <DialogTitle>
                    {t('customer_accounts.next_payment_title', {
                        number: `#${preform.number}`,
                    })}
                </DialogTitle>
                <DialogDescription>
                    {t('customer_accounts.next_payment_hint')}
                </DialogDescription>
            </DialogHeader>
            <DateField
                control={form.control}
                name="next_payment_on"
                label={t('fields.next_payment_date')}
                min={todayIsoDate()}
            />
            <Footer
                submitting={submitting}
                onClose={onClose}
                label={t('common.save')}
            />
        </form>
    );
}

/**
 * Correct a mistake: the payment stays on record, struck through, and no
 * longer counts. A transfer's two halves are voided together; a share of a
 * pay on account asks whether the whole payment goes with it.
 */
export function VoidPaymentDialog({
    payment,
    onClose,
}: {
    payment: Payment | null;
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
    payment: Payment;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);
    const onAccount = Boolean(payment.account_payment_id);
    const form = useZodForm({
        schema: z.object({
            scope: z.enum(['group', 'one']),
            reason: z.string().trim().min(1).max(2000),
        }),
        defaultValues: { scope: 'group', reason: '' },
    });

    const submit = form.handleSubmit((data) => {
        router.post(
            voidRoute.url(payment.id),
            {
                reason: data.reason,
                ...(onAccount ? { scope: data.scope } : {}),
            },
            visitOptions(setSubmitting, onClose, form.setServerErrors),
        );
    });

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <DialogHeader>
                <DialogTitle>
                    {t('payments.void_title', {
                        amount: formatMoney(payment.amount),
                    })}
                </DialogTitle>
                <DialogDescription>
                    {payment.kind === 'transfer_in' ||
                    payment.kind === 'transfer_out'
                        ? t('payments.void_transfer_hint')
                        : onAccount
                          ? t('payments.void_group_hint')
                          : t('payments.void_hint')}
                </DialogDescription>
            </DialogHeader>
            {onAccount && (
                <ChoiceField
                    control={form.control}
                    name="scope"
                    label={t('payments.void_scope')}
                    options={[
                        {
                            value: 'group',
                            label: t('payments.void_scope_group'),
                        },
                        { value: 'one', label: t('payments.void_scope_one') },
                    ]}
                />
            )}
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
                label={t('payments.void')}
            />
        </form>
    );
}

/** Give back money held on a cancelled preform. */
export function RefundDialog({
    preform,
    onClose,
}: {
    /** The cancelled preform and what it holds. */
    preform: HoldingPreform | null;
    onClose: () => void;
}) {
    return (
        <PaymentDialog open={preform !== null} onClose={onClose}>
            {preform && <RefundForm preform={preform} onClose={onClose} />}
        </PaymentDialog>
    );
}

function RefundForm({
    preform,
    onClose,
}: {
    preform: HoldingPreform;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);
    const form = useZodForm({
        schema: z.object({
            amount: amountUpTo(t, preform.held),
            method: z.enum(PAYMENT_METHODS),
            paid_on: paymentDate(t, preform),
            note: z.string().trim().max(2000),
        }),
        defaultValues: {
            amount: preform.held,
            method: 'cash',
            paid_on: todayIsoDate(),
            note: '',
        },
    });

    const submit = form.handleSubmit((data) => {
        router.post(
            refundRoute.url(preform.id),
            { ...data, note: data.note || null },
            visitOptions(setSubmitting, onClose, form.setServerErrors),
        );
    });

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <DialogHeader>
                <DialogTitle>
                    {t('payments.refund_title', {
                        number: `#${preform.number}`,
                    })}
                </DialogTitle>
                <DialogDescription>
                    {t('payments.refund_hint', {
                        amount: formatMoney(preform.held),
                    })}
                </DialogDescription>
            </DialogHeader>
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
                options={methodOptions(t)}
            />
            <DateField
                control={form.control}
                name="paid_on"
                label={t('fields.date')}
                min={preform.order_date}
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
            <Footer
                submitting={submitting}
                onClose={onClose}
                label={t('payments.refund')}
            />
        </form>
    );
}

/** Move money held on a cancelled preform to another of the customer's preforms. */
export function TransferDialog({
    preform,
    targets,
    onClose,
}: {
    preform: HoldingPreform | null;
    /** The customer's other preforms that can take it. */
    targets: PayablePreform[];
    onClose: () => void;
}) {
    return (
        <PaymentDialog open={preform !== null} onClose={onClose}>
            {preform && (
                <TransferForm
                    preform={preform}
                    targets={targets}
                    onClose={onClose}
                />
            )}
        </PaymentDialog>
    );
}

function TransferForm({
    preform,
    targets,
    onClose,
}: {
    preform: HoldingPreform;
    targets: PayablePreform[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const [submitting, setSubmitting] = useState(false);
    const open = targets.filter((target) => toCents(target.remaining) > 0);
    const first = open[0];
    const defaultAmount = first
        ? String(
              Math.min(toCents(preform.held), toCents(first.remaining)) / 100,
          )
        : '';
    const form = useZodForm({
        schema: z
            .object({
                target_preform_id: z.string().min(1),
                amount: amountUpTo(t, preform.held),
                paid_on: paymentDate(t, preform),
                note: z.string().trim().max(2000),
            })
            // The move is dated on both preforms.
            .superRefine((data, context) => {
                const target = open.find(
                    (candidate) =>
                        String(candidate.id) === data.target_preform_id,
                );

                if (target && data.paid_on < target.order_date) {
                    context.addIssue({
                        code: 'custom',
                        path: ['paid_on'],
                        message: beforeOrderMessage(t, target),
                    });
                }
            }),
        defaultValues: {
            target_preform_id: first ? String(first.id) : '',
            amount: defaultAmount,
            paid_on: todayIsoDate(),
            note: '',
        },
    });

    const chosen = open.find(
        (target) => String(target.id) === form.watch('target_preform_id'),
    );
    // The later of the two order dates.
    const earliest =
        chosen && chosen.order_date > preform.order_date
            ? chosen.order_date
            : preform.order_date;

    const submit = form.handleSubmit((data) => {
        router.post(
            transferRoute.url(preform.id),
            {
                target_preform_id: Number(data.target_preform_id),
                amount: data.amount,
                paid_on: data.paid_on,
                note: data.note || null,
            },
            visitOptions(setSubmitting, onClose, form.setServerErrors),
        );
    });

    return (
        <form onSubmit={submit} noValidate className="grid gap-4">
            <DialogHeader>
                <DialogTitle>
                    {t('payments.move_title', {
                        number: `#${preform.number}`,
                    })}
                </DialogTitle>
                <DialogDescription>
                    {t('payments.move_hint', {
                        amount: formatMoney(preform.held),
                    })}
                </DialogDescription>
            </DialogHeader>
            {open.length === 0 ? (
                <p className="rounded-lg bg-muted px-3 py-2 text-sm text-muted-foreground">
                    {t('payments.no_targets')}
                </p>
            ) : (
                <>
                    <SelectField
                        control={form.control}
                        name="target_preform_id"
                        label={t('payments.fields.target_preform')}
                        required
                        options={open.map((target) => ({
                            value: String(target.id),
                            label: t('payments.preform_option', {
                                number: `#${target.number}`,
                                amount: formatMoney(target.remaining),
                            }),
                        }))}
                    />
                    <MoneyField
                        control={form.control}
                        name="amount"
                        label={t('fields.amount')}
                        required
                    />
                    <DateField
                        control={form.control}
                        name="paid_on"
                        label={t('fields.date')}
                        min={earliest}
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
                </>
            )}
            {open.length === 0 ? (
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        {t('common.close')}
                    </Button>
                </DialogFooter>
            ) : (
                <Footer
                    submitting={submitting}
                    onClose={onClose}
                    label={t('payments.move')}
                />
            )}
        </form>
    );
}
