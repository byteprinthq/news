import { useEffect, useRef, useState } from 'react';
import { Button, Dialog, Portal } from '@pterodactyl/sdk';
import type { Shown } from './api';
import { Room } from './Line';
import { NoteCard } from './NoteCard';
import { mark } from './mark';
import { useWords } from './words';

/** Pressed on this visit. When that cannot be saved, the note goes on as the quiet line: nothing may stand in the way of somebody who has read it. */
export const pressed = new Set<number>();

/**
 * Which of the louder notes stand in the way now. A dialog only opens together with a page, never while somebody is typing on one;
 * until then its note is in the quiet line like all others.
 */
export function useLoud(notes: Shown[], ready: boolean, page: string) {
    const [open, setOpen] = useState<number[]>([]);
    const latest = useRef(notes);
    latest.current = notes;
    useEffect(() => {
        if (ready) setOpen(latest.current.filter((note) => note.loud === 'dialog').map((note) => note.id));
    }, [ready, page]);

    const loud = notes.filter((note) => !pressed.has(note.id));

    return { banners: loud.filter((note) => note.loud === 'banner'), dialogs: loud.filter((note) => note.loud === 'dialog' && open.includes(note.id)) };
}

/** Closed for good by one press, on every device of this person. */
export function Loud({ banners, dialogs, onHeard }: { banners: Shown[]; dialogs: Shown[]; onHeard: (notes: Shown[]) => void }) {
    const { t, dir } = useWords();
    const cards = (notes: Shown[]) => (
        <div className='newsx-loud-cards'>
            {notes.map((note) => (
                <NoteCard key={note.id} note={note} />
            ))}
        </div>
    );

    return (
        <>
            {banners.length > 0 && (
                <Portal>
                    <div className='newsx-edge'>
                        <section dir={dir} className='newsx-root newsx-banner' aria-label={t('title')}>
                            {cards(banners)}
                            <div className='newsx-buttons'>
                                <Button onClick={() => onHeard(banners)}>{t('understood')}</Button>
                            </div>
                        </section>
                    </div>
                    <Room />
                </Portal>
            )}
            {dialogs.length > 0 && (
                <Dialog open onClose={() => onHeard(dialogs)} title={t('title')} hideCloseIcon preventExternalClose>
                    <div ref={mark} dir={dir} className='newsx-root newsx-dialog'>
                        {cards(dialogs)}
                        <div className='newsx-buttons'>
                            <Button autoFocus onClick={() => onHeard(dialogs)}>
                                {t('understood')}
                            </Button>
                        </div>
                    </div>
                </Dialog>
            )}
        </>
    );
}
