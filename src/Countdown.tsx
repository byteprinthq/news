import { useSyncExternalStore } from 'react';
import type { Card } from './api';
import { useWords } from './words';

// One clock for every countdown on the page. It only runs while there is one.
let now = Date.now();
let clock: ReturnType<typeof setInterval> | undefined;
const listeners = new Set<() => void>();
const listen = (tell: () => void) => {
    listeners.add(tell);
    now = Date.now();
    clock ??= setInterval(() => {
        now = Date.now();
        listeners.forEach((one) => one());
    }, 15_000);

    return () => {
        listeners.delete(tell);
        if (listeners.size) return;
        clearInterval(clock);
        clock = undefined;
    };
};

/** "in 45 minutes", "in 5 hours", "in 3 days", the way each language says it. */
export function ahead(milliseconds: number, locale: string): string {
    const minutes = Math.max(1, Math.ceil(milliseconds / 60_000));
    const say = new Intl.RelativeTimeFormat(locale, { numeric: 'always' });

    return minutes <= 90 ? say.format(minutes, 'minute') : minutes <= 36 * 60 ? say.format(Math.round(minutes / 60), 'hour') : say.format(Math.round(minutes / 1440), 'day');
}

/** How long until planned work begins, and while it goes on until it ends. The exact time stands in the note. */
export function Countdown({ note }: { note: Pick<Card, 'kind' | 'start' | 'end' | 'over'> }) {
    return note.kind === 'work' && !note.over && note.start && note.end ? <Running start={note.start} end={note.end} /> : null;
}

function Running({ start, end }: { start: string; end: string }) {
    const { t, locale } = useWords();
    const time = useSyncExternalStore(listen, () => now);
    const [begins, ends] = [new Date(start).getTime(), new Date(end).getTime()];
    if (ends <= time) return null;

    return <span className='newsx-count-down'>{begins > time ? t('count.begins', { when: ahead(begins - time, locale) }) : t('count.ends', { when: ahead(ends - time, locale) })}</span>;
}
