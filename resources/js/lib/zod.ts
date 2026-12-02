import * as z from 'zod';
import type { $ZodErrorMap } from 'zod/v4/core';
import type { TranslateFn } from '@/hooks/use-translation';
import { todayIsoDate } from '@/lib/format';

const numericOrigins = new Set(['number', 'int', 'bigint']);

/**
 * Build a zod error map that speaks the current UI language.
 *
 * Messages written on the schema itself win over this map, so a schema
 * built with `t()` can still give a field its own wording.
 */
export function makeZodErrorMap(t: TranslateFn): $ZodErrorMap {
    return (issue) => {
        switch (issue.code) {
            case 'invalid_type':
                return issue.input === undefined || issue.input === null
                    ? t('zod.required')
                    : issue.expected === 'number'
                      ? t('zod.number')
                      : t('zod.invalid');

            case 'too_small': {
                const minimum = Number(issue.minimum);

                if (issue.origin === 'string') {
                    return minimum <= 1
                        ? t('zod.required')
                        : t('zod.string_min', { min: minimum });
                }

                if (numericOrigins.has(issue.origin)) {
                    return issue.inclusive === false
                        ? t('zod.number_gt', { min: minimum })
                        : t('zod.number_min', { min: minimum });
                }

                if (issue.origin === 'array' || issue.origin === 'set') {
                    return t('zod.array_min', { min: minimum });
                }

                return t('zod.invalid');
            }

            case 'too_big': {
                const maximum = Number(issue.maximum);

                if (issue.origin === 'string') {
                    return t('zod.string_max', { max: maximum });
                }

                if (numericOrigins.has(issue.origin)) {
                    return t('zod.number_max', { max: maximum });
                }

                if (issue.origin === 'array' || issue.origin === 'set') {
                    return t('zod.array_max', { max: maximum });
                }

                return t('zod.invalid');
            }

            case 'invalid_format':
                switch (issue.format) {
                    case 'email':
                        return t('zod.email');
                    case 'url':
                        return t('zod.url');
                    case 'date':
                    case 'datetime':
                        return t('zod.date');
                    default:
                        return t('zod.format');
                }

            case 'invalid_value':
                return t('zod.choice');

            case 'invalid_union':
                // `optionalIsoDate()`: text that is neither empty nor a date.
                return issue.errors.some((inner) =>
                    inner.some(
                        (item) =>
                            item.code === 'invalid_format' &&
                            item.format === 'date',
                    ),
                )
                    ? t('zod.date')
                    : t('zod.invalid');

            default:
                return t('zod.invalid');
        }
    };
}

/**
 * A calendar date as sent to Laravel (yyyy-MM-dd), the value of `DateField`.
 * Empty fails as "required"; anything else invalid as "Enter a valid date".
 */
export function isoDate() {
    return z.iso.date();
}

/**
 * An optional calendar date. `DateField` hands over `null` when the box is
 * empty (or was cleared) and the form starts with `''`, so both mean "no date".
 * Text that isn't a date still fails as "Enter a valid date".
 */
export function optionalIsoDate() {
    return z.union([z.iso.date(), z.literal(''), z.null()]);
}

/** An optional date that is today or later (the server's `after_or_equal:today`). */
export function optionalUpcomingIsoDate(message: string) {
    return optionalIsoDate().refine(
        (value) => !value || value >= todayIsoDate(),
        { error: message },
    );
}

/** A date that may be today or earlier (the server's `before_or_equal:today`). */
export function pastIsoDate(message: string) {
    return isoDate().refine((value) => value <= todayIsoDate(), {
        error: message,
    });
}

const MONEY = /^\d{1,7}(\.\d{1,2})?$/;

/**
 * A USD amount typed in a MoneyField ("1250" or "1250.50"), kept as a string
 * so no float maths happens on stored values. Optional amounts accept "".
 */
export function moneyString(message: string, { required = false } = {}) {
    const base = z.string().trim();

    return required
        ? base.min(1).regex(MONEY, { error: message })
        : base.refine((value) => value === '' || MONEY.test(value), {
              error: message,
          });
}

/**
 * A length in whole centimetres, 1 to 2000, or empty. Kept as a string until
 * it is sent (an empty box is "no measurement").
 */
export function centimetres(message: string) {
    return z
        .string()
        .trim()
        .refine(
            (value) =>
                value === '' ||
                (/^[0-9]{1,4}$/.test(value) &&
                    Number(value) >= 1 &&
                    Number(value) <= 2000),
            { error: message },
        );
}
