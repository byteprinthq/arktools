/** The words of one language as the panel hands them out: groups inside groups. */
export type Texts = { [key: string]: string | Texts };

const NAME = 'ext-arktools::ui';

/** The panel's route for words knows two letters: "zh-Hans" is asked for as "zh". */
export const short = (locale: string): string => locale.toLowerCase().slice(0, 2);

const find = (texts: Texts, key: string): string | undefined => {
    const found = key.split('.').reduce<string | Texts | undefined>((from, part) => (typeof from === 'object' ? from[part] : undefined), texts);
    return typeof found === 'string' ? found : undefined;
};

/**
 * The language of the reader, and English behind it for what is missing there. A request that fails is an error, so it is tried again;
 * nothing half loaded is kept. `ask` answers as /locales/locale.json does: {language: {namespace: words}}.
 */
export const load = async (ask: (language: string) => Promise<Record<string, Record<string, Texts>>>, language: string): Promise<Texts[]> => {
    const one = async (code: string): Promise<Texts> => (await ask(code))[code]?.[NAME] ?? {};
    const all = await Promise.all(language === 'en' ? [one('en')] : [one(language), one('en')]);
    if (Object.keys(all[all.length - 1]!).length === 0) throw new Error('no words');
    return all;
};

/** One text with its values put in; empty as long as nothing is loaded. A number picks "about_few" where the language has one. */
export const fill = (all: Texts[] | undefined, key: string, values: Record<string, string | number> = {}, locale = 'en'): string => {
    if (!all) return '';
    const counted = typeof values.count === 'number' ? `${key}_${new Intl.PluralRules(locale).select(values.count)}` : null;
    let found: string | undefined;
    for (const texts of all) {
        found ??= (counted === null ? undefined : find(texts, counted)) ?? find(texts, key);
    }
    return (found ?? key).replace(/\{\{([\w.-]+)\}\}/g, (match, name: string) => (name in values ? String(values[name]) : match));
};
