import { createElement, type ComponentType } from 'react';
import { useExtensionTranslation } from './spoken';

export const LANGUAGES = ['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans'] as const;
export type Language = (typeof LANGUAGES)[number];
export const OWN_NAMES: Record<Language, string> = { en: 'English', ar: 'العربية', de: 'Deutsch', fr: 'Français', es: 'Español', ru: 'Русский', 'zh-Hans': '简体中文' };

/** "zh", "zh-CN" and "zh-Hans" are the same to us. */
export const known = (locale: string): Language => LANGUAGES.find((one) => one.slice(0, 2) === locale.slice(0, 2).toLowerCase()) ?? 'en';
export const side = (language: string) => (language.startsWith('ar') ? ('rtl' as const) : ('ltr' as const));

/** The words of resources/lang/<language>/ui.php, from the build. Until they are there `ready` is false, every word is empty and nothing is drawn (see `whenWorded`). */
export function useWords() {
    const { t: say, locale, ready } = useExtensionTranslation('ui');
    // The name of a word is no text for people.
    const t = (key: string, names: Record<string, string | number> = {}) => {
        const said = say(key, names);

        return said === key ? '' : said;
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
