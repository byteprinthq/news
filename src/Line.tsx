import { useEffect, useId, useLayoutEffect, useRef, useState, type RefObject } from 'react';
import { http, NamedIcon, PanelLink, Portal, toast, httpErrorToHuman, usePanelLocation, type SdkServer, type SlotComponentProps } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { base, nowQuery, signinQuery, type Card, type Shown } from './api';
import { Countdown } from './Countdown';
import { Loud, pressed, useLoud } from './Loud';
import { Dot, NoteCard, tone, useMeaning } from './NoteCard';
import { side, useWords, whenWorded } from './words';

/** The title of the first note and how many more there are. One quiet line, wherever it stands. */
export function LineText({ notes }: { notes: Card[] }) {
    const first = notes[0]!;
    const meaning = useMeaning();

    return (
        <>
            <Dot tone={tone(first)} />
            <span className='newsx-hidden'>{meaning(first)}: </span>
            <span className='newsx-line-title' lang={first.language} dir={side(first.language)}>
                {first.title || '…'}
            </span>
            <Countdown note={first} />
            {notes.length > 1 && (
                <span className='newsx-line-more' dir='ltr'>
                    +{notes.length - 1}
                </span>
            )}
        </>
    );
}

export const CloseSign = () => <NamedIcon name='x' size={16} aria-hidden />;

/**
 * Never takes room from the page: at the top it stands in the empty part of the bar, else it floats at the lower edge.
 * So nothing on the page moves, however late the notes arrive.
 */
function Line({ notes, close, place }: { notes: Card[]; close: (note: Card) => void; place: 'bar' | 'edge' }) {
    const { t, dir } = useWords();
    const [open, setOpen] = useState(false);
    const [at, setAt] = useState<{ top: number; start: number } | null>(null);
    const line = useRef<HTMLDivElement>(null);
    const box = useRef<HTMLDivElement>(null);
    const button = useRef<HTMLButtonElement>(null);
    const id = useId();
    const first = notes[0]!;

    // The box hangs under the line in the bar and stands above the line at the edge.
    const show = () => {
        const { bottom, right } = line.current!.getBoundingClientRect();
        setAt({ top: bottom, start: right });
        setOpen((was) => !was);
    };
    useEffect(() => {
        if (!open) return;
        box.current?.focus({ preventScroll: true });
        const key = (event: KeyboardEvent) => {
            if (event.key !== 'Escape') return;
            setOpen(false);
            button.current?.focus();
        };
        const press = (event: PointerEvent) => {
            const target = event.target as Node;
            if (!box.current?.contains(target) && !line.current?.contains(target)) setOpen(false);
        };
        const away = () => place === 'bar' && setOpen(false);
        addEventListener('keydown', key);
        addEventListener('pointerdown', press);
        addEventListener('resize', away);

        return () => {
            removeEventListener('keydown', key);
            removeEventListener('pointerdown', press);
            removeEventListener('resize', away);
        };
    }, [open, place]);

    const cards = open && (
        <div
            ref={box}
            id={id}
            role='dialog'
            aria-label={t('title')}
            tabIndex={-1}
            dir={dir}
            className='newsx-root newsx-box'
            data-place={place}
            style={place === 'bar' && at ? { top: Math.max(8, at.top + 6), left: Math.max(8, Math.min(at.start - 416, innerWidth - 424)) } : undefined}
        >
            {notes.map((note) => (
                <NoteCard
                    key={note.id}
                    note={note}
                    close={
                        note.closable && (
                            <button type='button' className='newsx-close' title={t('close_me')} aria-label={t('close_one', { title: note.title })} onClick={() => close(note)}>
                                <CloseSign />
                            </button>
                        )
                    }
                />
            ))}
        </div>
    );
    const text = (
        <div ref={line} dir={dir} className='newsx-root newsx-line' data-place={place} role='region' aria-label={t('title')}>
            <button ref={button} type='button' className='newsx-line-open' aria-expanded={open} aria-controls={open ? id : undefined} onClick={show}>
                <LineText notes={notes} />
            </button>
            {first.closable && !open && (
                <button type='button' className='newsx-close' title={t('close_me')} aria-label={t('close_one', { title: first.title })} onClick={() => close(first)}>
                    <CloseSign />
                </button>
            )}
        </div>
    );

    return place === 'bar' ? (
        <>
            {text}
            <Portal>{cards}</Portal>
        </>
    ) : (
        <Portal>
            <div className='newsx-edge'>
                {cards}
                {text}
            </div>
            <Room />
        </Portal>
    );
}

/** The end of a long page stays reachable under the line at the edge. A page that does not scroll is left alone. */
export function Room() {
    useEffect(() => {
        const { body, documentElement: root } = document;
        const before = body.style.paddingBottom;
        const see = () => {
            const long = root.scrollHeight - (body.style.paddingBottom ? 72 : 0) > innerHeight;
            body.style.paddingBottom = long ? '4.5rem' : before;
        };
        see();
        const watch = new ResizeObserver(see);
        watch.observe(root);

        return () => {
            watch.disconnect();
            body.style.paddingBottom = before;
        };
    }, []);

    return null;
}

/** How much of the bar is empty between the name of the panel and our button. 0: the theme has no such bar. */
function useFree(own: RefObject<HTMLElement | null>, on: boolean) {
    const [free, setFree] = useState(0);
    useLayoutEffect(() => {
        const logo = document.getElementById('logo');
        const me = own.current;
        if (!on || !logo || !me || !logo.parentElement?.contains(me)) {
            setFree(0);
            return;
        }
        const measure = () => {
            const text = document.createRange();
            text.selectNodeContents(logo.querySelector('a') ?? logo);
            const name = text.getBoundingClientRect();
            const mine = me.getBoundingClientRect();
            setFree(Math.floor(mine.left > name.left ? mine.left - name.right : name.left - mine.right) - 32);
        };
        measure();
        const watch = new ResizeObserver(measure);
        watch.observe(logo);
        void document.fonts?.ready.then(measure);

        return () => watch.disconnect();
    }, [own, on]);

    return free;
}

/** In the bar of every page: the way to everything that was, a small number for what is new, and the line. */
function BarPart({ compact }: SlotComponentProps<undefined>) {
    const { t, language } = useWords();
    const { pathname } = usePanelLocation();
    const server = /^\/server\/([a-f0-9]{8})(\/|$)/.exec(pathname)?.[1];
    const { data } = useQuery(nowQuery(language, server));
    const client = useQueryClient();
    const own = useRef<HTMLDivElement>(null);
    // On its own page everything can be read in full.
    const here = (data?.notes ?? []).filter((note) => !/^\/account\/news/.test(pathname) && isHere(note, pathname, server));
    const { banners, dialogs } = useLoud(here, !!data, pathname);
    // Each note stands in one place at a time.
    const notes = here.filter((note) => !banners.includes(note) && !dialogs.includes(note));
    const wantsBar = data?.line === 'top' && !compact;
    const free = useFree(own, wantsBar);
    const inBar = wantsBar && free >= 260;
    const unread = data?.unread ?? 0;

    const close = async (note: Card) => {
        const without = (old: typeof data) => old && { ...old, notes: old.notes.filter((one) => one.id !== note.id) };
        client.setQueriesData<typeof data>({ queryKey: ['newsx', 'now'] }, without);
        try {
            await http.post(`${base}/notes/${note.id}/close`);
        } catch (cause) {
            toast.error(httpErrorToHuman(cause));
        }
        void client.invalidateQueries({ queryKey: ['newsx', 'now'] });
    };

    const heard = async (some: Shown[]) => {
        const ids = some.map((note) => note.id);
        ids.forEach((id) => pressed.add(id));
        client.setQueriesData<typeof data>({ queryKey: ['newsx', 'now'] }, (old) => old && { ...old, notes: old.notes.filter((one) => !ids.includes(one.id) || !one.closable).map((one) => (ids.includes(one.id) ? { ...one, loud: 'no' as const } : one)) });
        try {
            await Promise.all(ids.map((id) => http.post(`${base}/notes/${id}/heard`)));
        } catch (cause) {
            // Taken back in the meantime: then there is nothing to say.
            if ((cause as { response?: { status?: number } }).response?.status !== 404) toast.error(httpErrorToHuman(cause));
        }
        void client.invalidateQueries({ queryKey: ['newsx', 'now'] });
    };

    // When planned work begins or ends, what stands here is out of date. One clock for the nearest of these moments.
    const next = Math.min(...(data?.notes ?? []).flatMap((note) => (note.kind === 'work' ? [note.start, note.end] : [])).map((at) => (at ? new Date(at).getTime() : 0)).filter((at) => at > Date.now()));
    useEffect(() => {
        if (next - Date.now() > 86_400_000) return;
        const then = setTimeout(() => void client.invalidateQueries({ queryKey: ['newsx', 'now'] }), Math.max(0, next - Date.now()) + 1500);

        return () => clearTimeout(then);
    }, [next, client]);

    return (
        <div ref={own} className='newsx-bar' style={{ '--newsx-free': `${Math.min(free, 560)}px` } as React.CSSProperties}>
            {inBar && notes.length > 0 && <Line notes={notes} close={(note) => void close(note)} place='bar' />}
            <PanelLink destination={{ extension: 'news', screen: 'news' }} className='newsx-bell' aria-label={unread ? t('bell_new', { count: unread }) : t('title')} title={t('title')}>
                <NamedIcon name='megaphone' size={20} aria-hidden />
                {unread > 0 && (
                    <span className='newsx-count' aria-hidden>
                        {unread > 99 ? '99+' : unread}
                    </span>
                )}
            </PanelLink>
            <Loud banners={banners} dialogs={dialogs} onHeard={(some) => void heard(some)} />
            {data && !inBar && notes.length > 0 && banners.length === 0 && <Line notes={notes} close={(note) => void close(note)} place='edge' />}
        </div>
    );
}

export function isHere(note: Shown, pathname: string, server?: string) {
    return note.place === 'list' ? pathname === '/' : note.place === 'everywhere' || note.place === 'admins' || note.place === 'people' ? true : !!server && !!note.servers?.includes(server);
}

/** Beside the name of a server in the list: this one is concerned. */
function OnServerPart({ data: server }: SlotComponentProps<SdkServer>) {
    const { language } = useWords();
    const { data } = useQuery(nowQuery(language));
    const note = data?.notes.find((one) => one.servers?.includes(server.attributes.identifier));
    const meaning = useMeaning();

    return note ? (
        <span className='newsx-root newsx-on' title={note.title}>
            <Dot tone={tone(note)} />
            {note.kind === 'work' && !note.over && note.end ? <Countdown note={note} /> : <span className='newsx-on-text'>{meaning(note)}</span>}
        </span>
    ) : null;
}

const KEEP = 'newsx-closed';
const closedHere = (): string[] => {
    try {
        return JSON.parse(localStorage.getItem(KEEP) ?? '[]') as string[];
    } catch {
        return [];
    }
};

/** For people who are not signed in. What they close is remembered in their browser and nowhere else. */
function SignInPart() {
    const { language } = useWords();
    const { data } = useQuery(signinQuery(language));
    const [closed, setClosed] = useState(closedHere);
    const key = (note: Card) => `${note.id}:${note.at}`;
    const notes = (data?.notes ?? []).filter((note) => !note.closable || !closed.includes(key(note)));

    return notes.length > 0 ? (
        <Line
            notes={notes}
            place='edge'
            close={(note) => {
                const next = [...closed, key(note)].slice(-50);
                setClosed(next);
                try {
                    localStorage.setItem(KEEP, JSON.stringify(next));
                } catch {
                    // A browser that keeps nothing shows it again next time.
                }
            }}
        />
    ) : null;
}

function StatusLinkPart() {
    const { t, language, dir } = useWords();
    const { data } = useQuery(signinQuery(language));

    return data?.page ? (
        <p dir={dir} className='newsx-root newsx-status-link'>
            <a className='newsx-link' href={`${data.page}?lang=${language}`}>
                {t('status_link')}
            </a>
        </p>
    ) : null;
}

export const Bar = whenWorded(BarPart);
export const OnServer = whenWorded(OnServerPart);
export const SignIn = whenWorded(SignInPart);
export const StatusLink = whenWorded(StatusLinkPart);
