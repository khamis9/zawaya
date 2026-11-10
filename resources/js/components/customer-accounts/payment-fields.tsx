import type { Control, FieldValues, Path } from 'react-hook-form';
import * as z from 'zod';
import { ChoiceField, MoneyField } from '@/components/form/form-fields';
import { useTranslation } from '@/hooks/use-translation';
import type { TranslateFn as TranslateFunction } from '@/hooks/use-translation';
import { formatMoney } from '@/lib/format';
import { toCents } from '@/lib/preforms';
import { moneyString } from '@/lib/zod';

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

/**
 * The optional "Amount collected" of marking a preform delivered: empty or 0
 * records nothing.
 */
export function collectedSchema(t: TranslateFunction, remaining: string) {
    return {
        collected_amount: moneyString(t('zod.money')).refine(
            (value) => value === '' || toCents(value) <= toCents(remaining),
            {
                error: t('payments.errors.more_than', {
                    amount: formatMoney(remaining),
                }),
            },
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
