import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { useFieldArray, useWatch } from 'react-hook-form';
import * as z from 'zod';
import { DateDisplay } from '@/components/date-display';
import { DateField } from '@/components/form/date-field';
import {
    ChoiceField,
    MoneyField,
    TextareaField,
} from '@/components/form/form-fields';
import { Money } from '@/components/money';
import { Button } from '@/components/ui/button';
import {
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useAuthenticatedUser } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { useZodForm } from '@/hooks/use-zod-form';
import { formatMoney, todayIsoDate } from '@/lib/format';
import { fromCents, toCents } from '@/lib/preforms';
import { cn } from '@/lib/utils';
import { moneyString, optionalUpcomingIsoDate } from '@/lib/zod';
import { onAccount } from '@/routes/payments';
import {
    PAYMENT_METHODS,
    amountUpTo,
    beforeOrderMessage,
    methodOptions,
    paymentDate,
} from './payment-fields';
import { Footer, PaymentDialog, visitOptions } from './payment-dialogs';
import type { PayablePreform } from './payment-dialogs';

/** Oldest first: fill each preform's remaining before the next (as the server does). */
function oldestFirst(preforms: PayablePreform[], amount: string): string[] {
    let left = toCents(amount);

    return preforms.map((preform) => {
        const share = Math.min(left, toCents(preform.remaining));
        left -= share;

        return share > 0 ? fromCents(share) : '';
    });
}

/**
 * One amount from the customer, split over their preforms that still owe,
 * the oldest first. The split is only shown (and editable) when asked for,
 * and only when more than one preform owes.
 */
export function AccountPaymentDialog({
    open,
    onClose,
    customerId,
    preforms,
}: {
    open: boolean;
    onClose: () => void;
    customerId: number;
    /** Preforms that can take a payment and still owe, oldest first. */
    preforms: PayablePreform[];
}) {
    return (
        <PaymentDialog open={open} onClose={onClose} className="sm:max-w-xl">
            <AccountPaymentForm
                customerId={customerId}
                preforms={preforms}
                onClose={onClose}
            />
        </PaymentDialog>
    );
}

function AccountPaymentForm({
    customerId,
    preforms,
    onClose,
}: {
    customerId: number;
    preforms: PayablePreform[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const user = useAuthenticatedUser();
    const [submitting, setSubmitting] = useState(false);
    const [splitting, setSplitting] = useState(false);
    const owed = preforms.reduce(
        (sum, preform) => sum + toCents(preform.remaining),
        0,
    );
    const total = fromCents(owed);
    const sumOf = (rows: { amount?: string }[]) =>
        rows.reduce((sum, row) => sum + toCents(row.amount), 0);

    const form = useZodForm({
        schema: z
            .object({
                amount: amountUpTo(t, '9999999.99').refine(
                    (value) => toCents(value) <= owed,
                    {
                        error: t('payments.on_account_over', {
                            amount: formatMoney(total),
                        }),
                    },
                ),
                method: z.enum(PAYMENT_METHODS),
                paid_on: paymentDate(t),
                allocations: z.array(
                    z.object({ amount: moneyString(t('zod.money')) }),
                ),
                next_payment_on: optionalUpcomingIsoDate(t('zod.date_past')),
                note: z.string().trim().max(2000),
            })
            // Each share within its preform and not before its order, and
            // together exactly the amount.
            .superRefine((data, context) => {
                data.allocations.forEach((row, index) => {
                    const preform = preforms[index];

                    if (!preform || toCents(row.amount) === 0) {
                        return;
                    }

                    const message =
                        toCents(row.amount) > toCents(preform.remaining)
                            ? t('payments.errors.more_than', {
                                  amount: formatMoney(preform.remaining),
                              })
                            : data.paid_on < preform.order_date
                              ? beforeOrderMessage(t, preform)
                              : null;

                    if (message) {
                        context.addIssue({
                            code: 'custom',
                            path: ['allocations', index, 'amount'],
                            message,
                        });
                    }
                });

                if (sumOf(data.allocations) !== toCents(data.amount)) {
                    context.addIssue({
                        code: 'custom',
                        path: ['allocations'],
                        message: t('payments.errors.split_mismatch', {
                            amount: formatMoney(data.amount || '0'),
                        }),
                    });
                }
            }),
        defaultValues: {
            amount: '',
            method: 'cash',
            paid_on: todayIsoDate(),
            allocations: preforms.map(() => ({ amount: '' })),
            next_payment_on: '',
            note: '',
        },
    });

    const { fields } = useFieldArray({
        control: form.control,
        name: 'allocations',
    });
    const amount = useWatch({ control: form.control, name: 'amount' });
    const rows = useWatch({ control: form.control, name: 'allocations' });

    // A new amount is split again; editing a share keeps what was typed.
    const { setValue, clearErrors } = form;

    useEffect(() => {
        oldestFirst(preforms, amount).forEach((share, index) =>
            setValue(`allocations.${index}.amount`, share),
        );
        clearErrors('allocations');
        // Only the amount: a reload of the account must not undo a typed split.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [amount]);

    const applied = sumOf(rows);
    const splitError =
        form.formState.errors.allocations?.root?.message ??
        form.formState.errors.allocations?.message;
    // With the split hidden, a share's error (a date before its order) still
    // has to be seen.
    const shareError = preforms
        .map((_, index) => form.formState.errors.allocations?.[index]?.amount)
        .find(Boolean)?.message;

    const submit = form.handleSubmit((data) => {
        router.post(
            onAccount.url(customerId),
            {
                amount: data.amount,
                method: data.method,
                paid_on: data.paid_on,
                // Left out unless the split was opened: the server then fills
                // the oldest first.
                ...(splitting && {
                    allocations: preforms.map((preform, index) => ({
                        preform_id: preform.id,
                        amount: data.allocations[index]?.amount || '0',
                    })),
                }),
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
            </DialogHeader>
            <div className="grid gap-2">
                <MoneyField
                    control={form.control}
                    name="amount"
                    label={t('fields.amount')}
                    required
                />
                <DialogDescription>
                    {t('payments.on_account_default')}
                    {preforms.length > 1 && !splitting && (
                        <>
                            {' '}
                            <Button
                                type="button"
                                variant="link"
                                size="sm"
                                className="touch-hitbox h-auto p-0 text-caramel-ink"
                                onClick={() => setSplitting(true)}
                            >
                                {t('payments.on_account_change_split')}
                            </Button>
                        </>
                    )}
                </DialogDescription>
                {!splitting && shareError && (
                    <p role="alert" className="text-sm text-danger">
                        {shareError}
                    </p>
                )}
            </div>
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
                max={todayIsoDate()}
                required
            />
            {splitting && (
                <fieldset className="grid gap-2">
                    <legend className="mb-2 text-sm font-medium">
                        {t('payments.on_account_split')}
                    </legend>
                    <ul className="divide-y rounded-lg border">
                        {fields.map((field, index) => {
                            const preform = preforms[index];

                            return (
                                preform && (
                                    <li
                                        key={field.id}
                                        className="grid grid-cols-2 items-start gap-3 p-3"
                                    >
                                        <div className="space-y-0.5 text-sm">
                                            <p className="font-medium tabular">
                                                {t('preforms.singular')} #
                                                {preform.number}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                <DateDisplay
                                                    value={preform.order_date}
                                                />
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {t('fields.remaining')}{' '}
                                                <Money
                                                    amount={preform.remaining}
                                                    className="font-semibold text-foreground"
                                                />
                                            </p>
                                        </div>
                                        <MoneyField
                                            control={form.control}
                                            name={`allocations.${index}.amount`}
                                            label={t(
                                                'payments.on_account_apply',
                                                {
                                                    number: `#${preform.number}`,
                                                },
                                            )}
                                        />
                                    </li>
                                )
                            );
                        })}
                    </ul>
                    <p
                        aria-live="polite"
                        className={cn(
                            'text-sm tabular',
                            applied === toCents(amount)
                                ? 'text-muted-foreground'
                                : 'text-danger',
                        )}
                    >
                        {t('payments.on_account_applied', {
                            applied: formatMoney(fromCents(applied)),
                            amount: formatMoney(fromCents(toCents(amount))),
                        })}
                    </p>
                    {splitError && (
                        <p role="alert" className="text-sm text-danger">
                            {splitError}
                        </p>
                    )}
                </fieldset>
            )}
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
