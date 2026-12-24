import { http, useExtensionTranslation } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useCallback } from 'react';
import { problem, type Say } from './api';
import { fill, load, short, type Texts } from './texts';

const ask = async (language: string) => (await http.get<Record<string, Record<string, Texts>>>('/locales/locale.json', { params: { locale: language, namespace: 'ext-arktools::ui' } })).data;

/**
 * The words of resources/lang/<language>/ui.php. Text for people never stands in the code.
 *
 * With any language but English the panel asks for two languages in one request ("de+en"), and its own route refuses that.
 * Nothing is loaded then and people would read the names of the words. In that case they are asked for one language at a time.
 */
export function useWords() {
    const { t: say, locale, ready } = useExtensionTranslation('ui');
    // Also while the panel is still loading: it returns the names of the words then, and nothing is better than those.
    const missing = say('title') === 'title';
    const language = short(locale);
    const { data } = useQuery({
        queryKey: ['arktools', 'words', language],
        queryFn: () => load(ask, language),
        enabled: missing && ready,
        staleTime: Infinity,
        gcTime: Infinity,
        // Asked for until it arrives, a little less often each time.
        retry: true,
        retryDelay: (failed) => Math.min(1000 * 2 ** failed, 30_000),
    });
    const t = useCallback<Say>((key, values) => (missing ? fill(data, key, values, locale) : say(key, values)), [say, missing, data, locale]);
    return { t, locale, problem: (error: unknown) => problem(t, error) };
}

const steps: [Intl.RelativeTimeFormatUnit, number][] = [
    ['year', 31_536_000],
    ['month', 2_592_000],
    ['day', 86_400],
    ['hour', 3600],
    ['minute', 60],
];

/** "3 hours ago", "in 13 days", in the language of the reader. */
export function when(date: string, locale: string): string {
    const seconds = (new Date(date).getTime() - Date.now()) / 1000;
    const format = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });
    const [unit, size] = steps.find(([, size]) => Math.abs(seconds) >= size) ?? ['second', 0];
    return format.format(size ? Math.round(seconds / size) : 0, unit);
}

export const exactly = (date: string, locale: string) =>
    new Intl.DateTimeFormat(locale, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }).format(new Date(date));

/** Sunday is 0, as in the game. 4 January 2026 was one. */
export const weekday = (day: number, locale: string, form: 'long' | 'short' = 'long') => new Intl.DateTimeFormat(locale, { weekday: form, timeZone: 'UTC' }).format(new Date(Date.UTC(2026, 0, 4 + day)));

export const number = (value: number, locale: string) => new Intl.NumberFormat(locale).format(value);

/** "12 min", "3 h 5 min", in the language of the reader. */
export function lasted(seconds: number, locale: string): string {
    const part = (value: number, unit: string) => new Intl.NumberFormat(locale, { style: 'unit', unit, unitDisplay: 'short' }).format(value);
    const minutes = Math.floor(seconds / 60);
    return minutes < 60 ? part(minutes, 'minute') : `${part(Math.floor(minutes / 60), 'hour')} ${part(minutes % 60, 'minute')}`;
}

/** A name from outside stands in a sentence without turning its direction. */
export const apart = (name: string) => `\u2068${name}\u2069`;

/** What stands between short facts in a row. */
export const comma = (locale: string) => (locale.startsWith('ar') ? '، ' : locale.startsWith('zh') ? '，' : ', ');
