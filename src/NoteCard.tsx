import type { ReactNode } from 'react';
import type { Card, Kind, Place } from './api';
import { Countdown } from './Countdown';
import { Markdown } from './Markdown';
import { side, useWords } from './words';

export const Dot = ({ tone }: { tone: Kind | 'quiet' }) => <span aria-hidden className='newsx-dot' data-tone={tone} />;

/** What the dot means, in words: the kind, or how far a trouble or the work is. */
export function useMeaning() {
    const { t } = useWords();

    return (note: Pick<Card, 'kind' | 'solved' | 'over' | 'running'>) =>
        note.kind === 'trouble' && (note.solved || note.over) ? t('is.solved') : note.kind === 'work' ? t(note.over ? 'is.done' : note.running ? 'is.running' : 'kind.work') : t(`kind.${note.kind}`);
}
export const tone = (note: Pick<Card, 'kind' | 'solved' | 'over'>): Kind | 'quiet' => (note.kind === 'trouble' && (note.solved || note.over) ? 'good' : note.over ? 'quiet' : note.kind);

const DAY: Intl.DateTimeFormatOptions = { day: 'numeric', month: 'short', year: 'numeric' };
const CLOCK: Intl.DateTimeFormatOptions = { hour: '2-digit', minute: '2-digit' };

export function Time({ at }: { at: string }) {
    const { locale } = useWords();

    return (
        <time dateTime={at}>
            <bdi>{new Date(at).toLocaleString(locale, { ...DAY, ...CLOCK })}</bdi>
        </time>
    );
}

/** "10 Dec 2026, 22:00 to 23:30", in the time of the person who reads. */
export function Span({ start, end }: { start: string; end: string }) {
    const { t, locale } = useWords();
    const sameDay = new Date(start).toDateString() === new Date(end).toDateString();

    return (
        <span>
            <Time at={start} /> {t('until')} {sameDay ? <time dateTime={end}><bdi>{new Date(end).toLocaleTimeString(locale, CLOCK)}</bdi></time> : <Time at={end} />}
        </span>
    );
}

export const Labels = ({ tags }: { tags: string[] }) =>
    tags.length > 0 && (
        <span className='newsx-tags'>
            {tags.map((tag) => (
                <bdi key={tag}>{tag}</bdi>
            ))}
        </span>
    );

/** One note in full. The same part shows it to people, in the list of everything, and in the preview while writing. */
export function NoteCard({ note, unread, close }: { note: Card & { place?: Place }; unread?: boolean; close?: ReactNode }) {
    const { t } = useWords();
    const meaning = useMeaning();

    return (
        <article className='newsx-card' data-kind={note.kind}>
            <header className='newsx-card-head'>
                <p className='newsx-meaning'>
                    <Dot tone={tone(note)} />
                    {meaning(note)}
                    {note.place === 'people' && <span className='newsx-quiet'>{t('to_you')}</span>}
                    {unread && <span className='newsx-new'>{t('new')}</span>}
                    <Labels tags={note.tags} />
                </p>
                {close}
            </header>
            <h3 className='newsx-title' lang={note.language} dir={side(note.language)}>
                {note.title || '…'}
            </h3>
            {note.start && note.end && (
                <p className='newsx-when'>
                    <Span start={note.start} end={note.end} />
                    <Countdown note={note} />
                    {note.repeat !== 'none' && <span className='newsx-quiet'>{t(`repeat.${note.repeat}`)}</span>}
                </p>
            )}
            {note.updates.length > 0 && (
                <ol className='newsx-steps'>
                    {note.updates.map((one) => (
                        <li key={one.id}>
                            <p>
                                <strong>{t(`step.${one.state}`)}</strong>{' '}
                                <span className='newsx-quiet'>
                                    <Time at={one.at} />
                                </span>
                            </p>
                            {one.text && (
                                <div className='newsx-text' lang={one.language} dir={side(one.language)}>
                                    <Markdown text={one.text} />
                                </div>
                            )}
                        </li>
                    ))}
                </ol>
            )}
            {note.text && (
                <div className='newsx-text' lang={note.language} dir={side(note.language)}>
                    <Markdown text={note.text} />
                </div>
            )}
            {(note.link || note.kind !== 'work') && (
                <footer className='newsx-card-foot'>
                    {note.link && (
                        <a className='newsx-link' href={note.link} target='_blank' rel='noopener noreferrer'>
                            {note.link_text || t('more')}
                        </a>
                    )}
                    <span className='newsx-quiet newsx-card-time'>
                        <Time at={note.at} />
                    </span>
                </footer>
            )}
        </article>
    );
}
