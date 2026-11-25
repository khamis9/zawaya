import * as z from 'zod';
import type { TranslateFn } from '@/hooks/use-translation';
import { listSeparator } from '@/lib/format';
import type { PasswordRules } from '@/types';

const LOWER = 'abcdefghijkmnpqrstuvwxyz';
const UPPER = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
const DIGITS = '23456789';
const SYMBOLS = '!@#$%*-_=+?';

/** Generated passwords are at least this long (production asks for 12). */
export const GENERATED_LENGTH = 16;

function pick(characters: string, random: number): string {
    return characters[random % characters.length];
}

/**
 * A random password with upper and lower case letters, digits and symbols
 * (meets the production password rules). Look-alike characters (0/O, 1/l/I)
 * are left out so it can be read aloud or copied by hand.
 */
export function generatePassword(length = GENERATED_LENGTH): string {
    const all = LOWER + UPPER + DIGITS + SYMBOLS;
    const random = new Uint32Array(length + 4);
    crypto.getRandomValues(random);

    const characters = [
        pick(LOWER, random[0]),
        pick(UPPER, random[1]),
        pick(DIGITS, random[2]),
        pick(SYMBOLS, random[3]),
        ...Array.from({ length: length - 4 }, (_, index) =>
            pick(all, random[index + 4]),
        ),
    ];

    // Shuffle so the guaranteed characters are not always first.
    const order = new Uint32Array(characters.length);
    crypto.getRandomValues(order);

    for (let index = characters.length - 1; index > 0; index--) {
        const swap = order[index] % (index + 1);
        [characters[index], characters[swap]] = [
            characters[swap],
            characters[index],
        ];
    }

    return characters.join('');
}

/**
 * The same checks as Laravel's Password rule (the leaked-password check only
 * happens on the server).
 */
export function meetsPasswordRules(
    value: string,
    rules: PasswordRules,
): boolean {
    return (
        // Code points, as PHP's mb_strlen counts them.
        Array.from(value).length >= rules.min &&
        (!rules.mixed_case ||
            /(\p{Ll}.*\p{Lu})|(\p{Lu}.*\p{Ll})/u.test(value)) &&
        (!rules.letters || /\p{L}/u.test(value)) &&
        (!rules.numbers || /\p{N}/u.test(value)) &&
        (!rules.symbols || /\p{Z}|\p{S}|\p{P}/u.test(value))
    );
}

/** "at least 12 characters, a number, a symbol" in the UI language. */
export function describePasswordRules(
    rules: PasswordRules,
    t: TranslateFn,
    locale: string,
): string {
    return [
        t('users.password_rules.min', { count: rules.min }),
        rules.mixed_case && t('users.password_rules.mixed_case'),
        rules.letters && !rules.mixed_case && t('users.password_rules.letters'),
        rules.numbers && t('users.password_rules.numbers'),
        rules.symbols && t('users.password_rules.symbols'),
        rules.uncompromised && t('users.password_rules.uncompromised'),
    ]
        .filter(Boolean)
        .join(listSeparator(locale));
}

/** A password an administrator sets, checked against Password::defaults(). */
export function passwordString(rules: PasswordRules, message: string) {
    return z
        .string()
        .min(1)
        .max(255)
        .refine((value) => value === '' || meetsPasswordRules(value, rules), {
            error: message,
        });
}
