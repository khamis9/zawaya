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

    return line;
}
