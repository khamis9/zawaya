import * as z from 'zod';
import type { $ZodErrorMap } from 'zod/v4/core';
import type { TranslateFn } from '@/hooks/use-translation';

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
