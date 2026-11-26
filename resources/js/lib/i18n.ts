import type messages from '../../../lang/en.json';

/**
 * Every UI translation key. `lang/en.json` is the source of truth; `lang/ar.json`
 * must define the same keys (enforced by TranslationParityTest).
 */
export type TranslationKey = keyof typeof messages;

export type Translations = Record<string, string>;

export type Replacements = Record<string, string | number>;

export type Locale = 'en' | 'ar';

export type Direction = 'ltr' | 'rtl';

/**
 * Translate a key, replacing Laravel-style `:placeholder` tokens.
 *
 * Longer placeholder names are replaced first so `:name` never clobbers `:name_full`.
 */
export function translate(
    translations: Translations,
    key: TranslationKey,
    replacements: Replacements = {},
): string {
    let line = translations[key] ?? key;

    const names = Object.keys(replacements).sort((a, b) => b.length - a.length);

    for (const name of names) {
        line = line.replaceAll(`:${name}`, String(replacements[name]));
    }

    return isolateLtrRuns(line);
}

/** Unicode bidi controls, by code point (invisible in source otherwise). */
const LRI = String.fromCodePoint(0x2066); // LTR isolate
const PDI = String.fromCodePoint(0x2069); // pop directional isolate
const MINUS = String.fromCodePoint(0x2212);

/** Arabic letters: a line containing one is laid out right to left. */
const ARABIC = new RegExp(
    `[${String.fromCodePoint(0x0600)}-${String.fromCodePoint(0x06ff)}]`,
);

/** A preform or order number (#12) or an amount ($1,250.00, −$30.00). */
const LTR_RUN = new RegExp(
    String.raw`(?<!${LRI})(#\s?\d[\d,]*|${MINUS}?\$\s?\d[\d,]*(?:\.\d+)?)`,
    'g',
);

/**
 * Inside Arabic text the bidi algorithm puts `#` and `$` on the wrong side
 * of the digits that follow ("12#", "671.00$"). Wrapping each number or
 * amount in an LTR isolate keeps it as written, the way <Money> and the
 * `#N` cells already show. English text is left as it is. The server does
 * the same for its messages (App\Support\Bidi).
 */
export function isolateLtrRuns(line: string): string {
    return ARABIC.test(line) ? line.replace(LTR_RUN, `${LRI}$1${PDI}`) : line;
}
