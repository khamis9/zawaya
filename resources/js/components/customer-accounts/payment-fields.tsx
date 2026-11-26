import type { Control, FieldValues, Path } from 'react-hook-form';
import * as z from 'zod';
import { ChoiceField, MoneyField } from '@/components/form/form-fields';
import { useTranslation } from '@/hooks/use-translation';
import type { TranslateFn as TranslateFunction } from '@/hooks/use-translation';
import { formatDate, formatMoney, todayIsoDate } from '@/lib/format';
import { toCents } from '@/lib/preforms';
import { moneyString, pastIsoDate } from '@/lib/zod';

export const PAYMENT_METHODS = ['cash', 'whish'] as const;

export function methodOptions(t: TranslateFunction) {
    return PAYMENT_METHODS.map((method) => ({
        value: method,
        label: t(`preforms.methods.${method}`),
    }));
}

/**
 * A required amount above 0 and at most `max` (a money string), checked in the
 * browser for a quick answer. The server checks again, under a lock.
 */
export function amountUpTo(t: TranslateFunction, max: string) {
    return moneyString(t('zod.money'), { required: true })
        .refine((value) => toCents(value) > 0, {
            error: t('payments.errors.amount_required'),
        })
        .refine((value) => toCents(value) <= toCents(max), {
            error: t('payments.errors.more_than', {
                amount: formatMoney(max),
            }),
        });
}

/** A preform a payment is dated against. */
export type DatedPreform = {
    number: number;
    /** yyyy-MM-dd */
    order_date: string;
};

/** "…a payment can't be dated before it", as the server words it. */
export function beforeOrderMessage(
    t: TranslateFunction,
    preform: DatedPreform,
): string {
    return t('payments.errors.before_order_date', {
        number: `#${preform.number}`,
        date: formatDate(preform.order_date),
    });
}

/**
 * A payment's date: today at the latest, and not before the order date of any
 * preform it is recorded on.
 */
export function paymentDate(
    t: TranslateFunction,
    ...preforms: (DatedPreform | undefined)[]
) {
    return pastIsoDate(t('zod.date_future')).superRefine((value, context) => {
        const early = preforms.find(
            (preform) => preform && value < preform.order_date,
        );

        if (early) {
            context.addIssue({
                code: 'custom',
                message: beforeOrderMessage(t, early),
            });
        }
    });
}

/**
 * The optional "Amount collected" of marking a preform delivered: empty or 0
 * records nothing. It is dated today, so the preform's order date must have
 * come.
 */
export function collectedSchema(
    t: TranslateFunction,
    preform: DatedPreform & { remaining: string },
) {
    return {
        collected_amount: moneyString(t('zod.money'))
            .refine(
                (value) =>
                    value === '' ||
                    toCents(value) <= toCents(preform.remaining),
                {
                    error: t('payments.errors.more_than', {
                        amount: formatMoney(preform.remaining),
                    }),
                },
            )
            .refine(
                (value) =>
                    toCents(value) === 0 ||
                    todayIsoDate() >= preform.order_date,
                { error: beforeOrderMessage(t, preform) },
            ),
        collected_method: z.enum(PAYMENT_METHODS),
    };
}

/** The amount and method of what was collected at the door. */
export function CollectedFields<TValues extends FieldValues>({
    control,
    remaining,
}: {
    control: Control<TValues>;
    remaining: string;
}) {
    const { t } = useTranslation();

    return (
        <div className="grid gap-4 rounded-xl border bg-muted/40 p-4">
            <MoneyField
                control={control}
                name={'collected_amount' as Path<TValues>}
                label={`${t('payments.fields.collected_amount')} (${t('common.optional')})`}
                description={t('payments.collected_hint', {
                    amount: formatMoney(remaining),
                })}
            />
            <ChoiceField
                control={control}
                name={'collected_method' as Path<TValues>}
                label={t('fields.payment_method')}
                options={methodOptions(t)}
            />
        </div>
    );
}

/** Server keys for the collected amount → form fields. */
export function collectedPayload(data: {
    collected_amount: string;
    collected_method: string;
}) {
    return toCents(data.collected_amount) > 0
        ? {
              collected_amount: data.collected_amount,
              collected_method: data.collected_method,
          }
        : {};
}
