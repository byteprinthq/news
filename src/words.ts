import { http, useExtensionTranslation } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { createElement, useSyncExternalStore, type ComponentType } from 'react';
import english from './english.json';

export const LANGUAGES = ['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans'] as const;
export type Language = (typeof LANGUAGES)[number];
export const OWN_NAMES: Record<Language, string> = { en: 'English', ar: 'العربية', de: 'Deutsch', fr: 'Français', es: 'Español', ru: 'Русский', 'zh-Hans': '简体中文' };

/** "zh", "zh-CN" and "zh-Hans" are the same to us. */
export const known = (locale: string): Language => LANGUAGES.find((one) => one.slice(0, 2) === locale.slice(0, 2).toLowerCase()) ?? 'en';
export const side = (language: string) => (language.startsWith('ar') ? ('rtl' as const) : ('ltr' as const));

/** The panel tries again and again when its words do not come. After this time we no longer wait for it. One clock for everything of ours. */
const PATIENCE = 8000;
let tired = false;
const waiting = new Set<() => void>();
setTimeout(() => {
    tired = true;
    waiting.forEach((tell) => tell());
}, PATIENCE);
const patience = (tell: () => void) => {
    waiting.add(tell);

    return () => void waiting.delete(tell);
};

/**
 * The words of resources/lang/<language>/ui.php. Text for people never stands in the code; english.json is made from the same list.
 *
 * Until the words are there `ready` is false, every word is empty and nothing is drawn (see `whenWorded`). For any language but English the panel asks
 * its own route for two languages at once ("ar+en"), and that route refuses: then they come from us. When that fails too, people read English, never the
 * name of a word.
 */
export function useWords() {
    const { t: panel, locale, ready: loaded } = useExtensionTranslation('ui');
    const asked = useSyncExternalStore(patience, () => tired) || loaded;
    const missing = asked && (!loaded || panel('title') === 'title');
    const { data, errorUpdateCount } = useQuery({
        queryKey: ['newsx', 'words', locale],
        queryFn: async () => (await http.get<{ words: Record<string, string> }>(`/status/words/${locale}`)).data.words,
        enabled: missing && known(locale) !== 'en',
        staleTime: Infinity,
        gcTime: Infinity,
        retry: 1,
        // Every part of ours asks here. One that is drawn later must not put the others back to waiting.
        retryOnMount: false,
    });
    const ready = asked && (!missing || known(locale) === 'en' || !!data || errorUpdateCount > 0);
    const t = (key: string, names: Record<string, string | number> = {}) => {
        if (!ready) return '';
        const said = missing ? key : panel(key, names);
        if (said !== key) return said;

        return (data?.[key] ?? (english as Record<string, string>)[key] ?? '').replace(/:([a-z_]+)/g, (all, name: string) => String(names[name] ?? all));
    };

    // The panel itself may stay left to right. What we write does not.
    return { t, ready, locale, language: known(locale), dir: side(locale) };
}

/** Draws nothing, and names nothing, before the words are there. */
export function whenWorded<Props extends object>(Part: ComponentType<Props>) {
    return function Worded(props: Props) {
        return useWords().ready ? createElement(Part, props) : null;
    };
}

export type Say = ReturnType<typeof useWords>['t'];
