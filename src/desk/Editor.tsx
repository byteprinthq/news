import { useEffect, useMemo, useState } from 'react';
import { Button, Dialog, http, Input, PageContentBlock, PageHeading, Select, Switch, TextArea, toast, useNavigationBlocker, type ScreenComponentProps } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { base, noteQuery, peopleQuery, problems, settingsQuery, TAGS, type Card, type Draft, type Kind, type Note, type Loud, type Place, type Repeat, type Saved } from '../api';
import { CloseSign, LineText } from '../Line';
import { Dot, NoteCard, Time } from '../NoteCard';
import { Choice, Field, Pending } from '../parts';
import { mark } from '../mark';
import { LANGUAGES, OWN_NAMES, side, useWords, whenWorded, type Language } from '../words';
import { useArea } from './area';
import SavedTexts from './SavedTexts';
import Tags from './Tags';
import Targets from './Targets';
import UpdateDialog, { LanguageTabs } from './UpdateDialog';
import { sure } from '../step';

const kinds: Kind[] = ['info', 'work', 'trouble', 'good'];
const places: Place[] = ['everywhere', 'list', 'nodes', 'eggs', 'servers', 'signin', 'admins', 'people'];
const louds: Loud[] = ['no', 'banner', 'dialog'];
const repeats: Repeat[] = ['none', 'daily', 'weekly', 'monthly'];
const ZONE = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';

const blank = (language: Language): Draft => ({
    published: false, kind: 'info', place: 'everywhere', targets: [], texts: {}, main: language, link: null, signin: false, status: false, closable: true, pinned: false,
    starts_at: null, ends_at: null, ahead: 24, repeat: 'none', repeat_until: null, zone: ZONE, mail: false, loud: 'no', tags: [], checks: [],
});

function Editor({ data }: ScreenComponentProps) {
    const id = data.params.note ?? 'new';
    const { t, language, dir } = useWords();
    const { data: note, error, refetch } = useQuery({ ...noteQuery(id), enabled: id !== 'new' });

    return (
        <PageContentBlock title={t(id === 'new' ? 'desk.new' : 'edit_title')}>
            <div dir={dir} className='newsx-root newsx-page'>
                {id === 'new' || note ? <Form key={id} start={note ?? blank(language)} note={note} /> : <Pending error={error} again={() => void refetch()} />}
            </div>
        </PageContentBlock>
    );
}

/** What stands in a field for date and time: the clock of the person who writes. */
const local = (at: string | null) => {
    if (!at) return '';
    const date = new Date(at);

    return new Date(date.getTime() - date.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
};
const later = (at: string, minutes: number) => new Date(new Date(at).getTime() + minutes * 60_000).toISOString();
const exact = (text: string) => (text && !Number.isNaN(new Date(text).getTime()) ? new Date(text).toISOString() : null);

function Form({ start, note }: { start: Draft; note?: Note }) {
    const { t, language } = useWords();
    const area = useArea();
    const client = useQueryClient();
    const [now, setNow] = useState<Draft>(() => ({ ...start, ahead: start.kind === 'work' ? start.ahead : 24 }));
    const [tab, setTab] = useState<Language>(start.texts[language] ? language : start.main);
    const [dirty, setDirty] = useState(false);
    const [wrong, setWrong] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState<'draft' | 'publish' | null>(null);
    const [telling, setTelling] = useState(false);
    const [leaving, setLeaving] = useState(false);
    useNavigationBlocker(dirty && !leaving, { confirm: sure(t('leave')) });
    useEffect(() => {
        if (leaving) void area.list();
        // Only once, after the page has let go of the question about unsaved work.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [leaving]);
    useEffect(() => {
        const first = document.querySelector('.newsx-editor .newsx-wrong');
        if (!first || !Object.keys(wrong).length) return;
        first.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        first.parentElement?.querySelector<HTMLElement>('input, textarea, button')?.focus({ preventScroll: true });
    }, [wrong]);

    const set = (more: Partial<Draft>) => {
        setNow((old) => ({ ...old, ...more }));
        setDirty(true);
    };
    const words = now.texts[tab] ?? { title: '', text: '' };
    const write = (more: Partial<typeof words>) => {
        const texts = { ...now.texts, [tab]: { ...words, ...more } };
        // The first language something is written in is the one all others fall back to.
        const main = now.texts[now.main]?.title?.trim() || texts[now.main]?.title?.trim() ? now.main : tab;
        set({ texts, main });
    };
    const guests = now.place === 'everywhere' || now.place === 'list' || now.place === 'signin';
    const letters = now.place !== 'signin';
    const many = now.place === 'nodes' || now.place === 'eggs' || now.place === 'servers' || now.place === 'people';
    const { data: people } = useQuery({ ...peopleQuery(now.place, now.targets, now.status), enabled: (now.mail || now.status) && letters && (!many || now.targets.length > 0) });
    // Only administrators know what the status page watches.
    const { data: settings } = useQuery({ ...settingsQuery, enabled: area.admin && guests && now.status });
    const checks = settings?.things.filter((one) => one.check) ?? [];

    const save = async (published: boolean) => {
        setBusy(published ? 'publish' : 'draft');
        try {
            const texts = { ...now.texts, [now.main]: now.texts[now.main] ?? { title: '', text: '' } };
            const body = { ...now, texts, published, link: now.link?.trim() || null };
            await (note ? http.put(`${base}/desk/${note.id}`, body) : http.post(`${base}/desk`, body));
            toast.success(t(published ? 'saved_live' : 'saved_draft'));
            await client.invalidateQueries({ queryKey: ['newsx'], refetchType: 'none' });
            setDirty(false);
            setLeaving(true);
        } catch (cause) {
            const found = problems(cause, t);
            setWrong(found);
            const lost = Object.keys(found).map((key) => /^texts\.([^.]+)/.exec(key)?.[1]).find(Boolean);
            if (lost) setTab(lost as Language);
            toast.error(found[''] ?? t('look_again'));
            setBusy(null);
        }
    };

    // How long the work of a saved text takes: the end follows the beginning until it is chosen by hand.
    const [length, setLength] = useState<number | null>(null);
    const use = (saved: Saved) => {
        const minutes = saved.minutes;
        setLength(minutes);
        setTab(saved.texts[tab]?.title?.trim() ? tab : saved.main);
        set({ kind: saved.kind, texts: saved.texts, main: saved.main, link: saved.link, tags: saved.tags, ahead: saved.ahead, ...(minutes && now.starts_at ? { ends_at: later(now.starts_at, minutes) } : {}) });
    };

    const planned = !!now.starts_at && new Date(now.starts_at).getTime() - (now.kind === 'work' ? now.ahead * 3_600_000 : 0) > Date.now();
    const shown = now.texts[tab]?.title?.trim() ? tab : now.main;
    const card: Card = useMemo(
        () => ({
            id: 0, kind: now.kind, title: now.texts[shown]?.title ?? '', text: now.texts[shown]?.text ?? '', link_text: now.texts[shown]?.link_text ?? '', language: shown,
            tags: now.tags.map((tag) => ((TAGS as readonly string[]).includes(tag) ? t(`tag.${tag}`) : tag)),
            link: /^https?:\/\/\S+$/.test(now.link ?? '') ? now.link : null, closable: now.closable, pinned: now.pinned, repeat: now.kind === 'work' ? now.repeat : 'none',
            start: now.kind === 'work' ? now.starts_at : null, end: now.kind === 'work' ? now.ends_at : null, running: false, over: false, solved: note?.solved ?? false, at: new Date().toISOString(),
            updates: (note?.updates ?? []).map((one) => ({ id: one.id, state: one.state, at: one.at, language: one.texts[shown] ? shown : now.main, text: one.texts[shown] ?? one.texts[now.main] ?? '' })),
        }),
        // The words of a language never change while it is shown.
        [now, shown, note, language],
    );
    const when = (key: 'starts_at' | 'ends_at' | 'repeat_until', label: string, help?: string) => (
        <Field id={`newsx-${key}`} label={label} help={now[key] ? <Time at={now[key]} /> : help} error={wrong[key]}>
            <Input id={`newsx-${key}`} type='datetime-local' value={local(now[key])} onChange={(event) => {
                    const at = exact(event.target.value);
                    if (key === 'ends_at') setLength(null);
                    set({ [key]: at, zone: ZONE, ...(key === 'starts_at' && at && length ? { ends_at: later(at, length) } : {}) });
                }} />
        </Field>
    );
    const toggle = (key: 'closable' | 'pinned' | 'signin' | 'status' | 'mail', help?: string, disabled = false) => (
        <Switch id={`newsx-${key}`} checked={now[key]} disabled={disabled} label={t(`set.${key}`)} description={help ?? t(`set.${key}_help`)} onChange={(on) => set({ [key]: on })} />
    );

    return (
        <>
            <PageHeading title={t(note ? 'edit_title' : 'desk.new')} description={t('edit_about')} />
            <div className='newsx-editor'>
                <div className='newsx-form'>
                    <section className='newsx-part'>
                        <Choice name='newsx-kind' label={t('desk.kind')} value={now.kind} onChange={(kind) => set({ kind })} options={kinds.map((value) => ({ value, label: <><Dot tone={value} />{t(`kind.${value}`)}</> }))} />
                        <SavedTexts draft={now} written={!!now.texts[now.main]?.title?.trim()} onUse={use} />
                        <LanguageTabs id='newsx-language' value={tab} onChange={setTab} filled={(one) => !!now.texts[one]?.title?.trim()} />
                        <Field id='newsx-title' label={t('set.title')} error={wrong[`texts.${tab}.title`]}>
                            <Input id='newsx-title' maxLength={120} dir={side(tab)} lang={tab} value={words.title} onChange={(event) => write({ title: event.target.value })} />
                        </Field>
                        <Field id='newsx-text' label={t('set.text')} help={t('set.text_help')} error={wrong[`texts.${tab}.text`]}>
                            <TextArea id='newsx-text' rows={7} maxLength={5000} dir={side(tab)} lang={tab} value={words.text} onChange={(event) => write({ text: event.target.value })} />
                        </Field>
                        <div className='newsx-two'>
                            <Field id='newsx-link' label={t('set.link')} error={wrong.link}>
                                <Input id='newsx-link' type='url' dir='ltr' placeholder='https://' maxLength={500} value={now.link ?? ''} onChange={(event) => set({ link: event.target.value })} />
                            </Field>
                            <Field id='newsx-link-text' label={t('set.link_text')} error={wrong[`texts.${tab}.link_text`]}>
                                <Input id='newsx-link-text' maxLength={60} dir={side(tab)} lang={tab} placeholder={t('more')} value={words.link_text ?? ''} onChange={(event) => write({ link_text: event.target.value })} />
                            </Field>
                        </div>
                        {LANGUAGES.some((one) => one !== now.main && !now.texts[one]?.title?.trim()) && now.texts[now.main]?.title?.trim() && (
                            <p className='newsx-help'>{t('fallback', { language: OWN_NAMES[now.main] })}</p>
                        )}
                    </section>

                    <section className='newsx-part'>
                        <h2>{t('desk.where')}</h2>
                        <Field id='newsx-place' label={t('set.place')} help={t(`place_help.${now.place}`)}>
                            <Select id='newsx-place' value={now.place} options={places.filter((value) => area.admin || (value !== 'admins' && value !== 'people')).map((value) => ({ value, label: t(`place.${value}`) }))} onChange={(value) => set({ place: value as Place, targets: [] })} />
                        </Field>
                        {many && <Targets key={now.place} kind={now.place as 'nodes'} value={now.targets} onChange={(targets) => set({ targets })} error={wrong.targets} />}
                        {guests && now.place !== 'signin' && toggle('signin')}
                        {guests ? toggle('status') : <p className='newsx-help'>{t('set.not_public')}</p>}
                        {guests && now.status && !!people?.guests && <p className='newsx-help'>{t('set.status_guests', { count: people.guests })}</p>}
                        {guests && now.status && checks.length > 0 && (
                            <Field label={t('set.checks')} help={now.kind === 'work' ? t('set.checks_help') : undefined} error={wrong.checks}>
                                <div className='newsx-chips' role='group' aria-label={t('set.checks')}>
                                    {checks.map((one) => (
                                        <button key={one.id} type='button' aria-pressed={now.checks.includes(one.id)} onClick={() => set({ checks: now.checks.includes(one.id) ? now.checks.filter((id) => id !== one.id) : [...now.checks, one.id] })}>
                                            <bdi>{one.name}</bdi>
                                        </button>
                                    ))}
                                </div>
                            </Field>
                        )}
                    </section>

                    <section className='newsx-part'>
                        <h2>{t('desk.when')}</h2>
                        <div className='newsx-two'>
                            {when('starts_at', t(now.kind === 'work' ? 'set.work_from' : 'set.from'), now.kind === 'work' ? undefined : t('set.from_help'))}
                            {when('ends_at', t(now.kind === 'work' ? 'set.work_to' : 'set.to'), now.kind === 'work' ? undefined : t('set.to_help'))}
                        </div>
                        {now.kind === 'work' && (
                            <div className='newsx-two'>
                                <Field id='newsx-ahead' label={t('set.ahead')} error={wrong.ahead}>
                                    <Select id='newsx-ahead' value={now.ahead} options={[...new Set([0, 1, 6, 12, 24, 72, 168, 336, now.ahead])].sort((a, b) => a - b).map((value) => ({ value, label: value === 0 ? t('ahead.none') : value % 24 ? t(`ahead.hours`, { count: value }) : t('ahead.days', { count: value / 24 }) }))} onChange={(value) => set({ ahead: Number(value) })} />
                                </Field>
                                <Field id='newsx-repeat' label={t('set.repeat')} error={wrong.repeat}>
                                    <Select id='newsx-repeat' value={now.repeat} options={repeats.map((value) => ({ value, label: t(`repeat.${value}`) }))} onChange={(value) => set({ repeat: value as Repeat })} />
                                </Field>
                                {now.repeat !== 'none' && when('repeat_until', t('set.repeat_until'), t('set.repeat_help'))}
                            </div>
                        )}
                        <p className='newsx-help'>
                            {t('set.zone')} <bdi>{now.zone}</bdi>
                        </p>
                    </section>

                    <section className='newsx-part'>
                        <h2>{t('set.how')}</h2>
                        {toggle('closable', t(now.closable ? 'set.closable_on' : 'set.closable_help'))}
                        {toggle('pinned')}
                        <Tags value={now.tags} onChange={(tags) => set({ tags })} error={wrong.tags} />
                        {area.admin && now.place !== 'signin' && (
                            <Field label={t('loud.title')} help={now.loud === 'no' ? undefined : t('loud.once')} error={wrong.loud}>
                                <Choice wide name='newsx-loud' label={t('loud.title')} value={now.loud} onChange={(loud) => set({ loud })} options={louds.map((value) => ({ value, label: t(`loud.${value}`), help: t(`loud.${value}_help`) }))} />
                            </Field>
                        )}
                        {letters && toggle('mail', note?.mailed ? t('set.mailed') : now.mail && people !== undefined ? t('set.mail_people', { count: people.people }) : undefined, note?.mailed)}
                    </section>

                    {note?.kind === 'trouble' && (
                        <section className='newsx-part'>
                            <h2>{t('update.all')}</h2>
                            {note.updates.length === 0 && <p className='newsx-quiet'>{t('update.none')}</p>}
                            <ul className='newsx-updates'>
                                {note.updates.map((one) => (
                                    <li key={one.id}>
                                        <span>
                                            <strong>{t(`step.${one.state}`)}</strong>{' '}
                                            <span className='newsx-quiet'>
                                                <Time at={one.at} />
                                            </span>
                                        </span>
                                        <RemoveUpdate note={note.id} update={one.id} />
                                    </li>
                                ))}
                            </ul>
                            <div>
                                <Button isSecondary onClick={() => setTelling(true)}>
                                    {t('update.add')}
                                </Button>
                            </div>
                            {telling && <UpdateDialog id={note.id} onClose={() => setTelling(false)} />}
                        </section>
                    )}
                </div>

                <aside className='newsx-preview' aria-label={t('preview')}>
                    <h2>{t('preview')}</h2>
                    <p className='newsx-help'>{t('preview_line')}</p>
                    <div className='newsx-line' data-place='still'>
                        <span className='newsx-line-open'>
                            <LineText notes={[card]} />
                        </span>
                        {card.closable && (
                            <span className='newsx-close' aria-hidden>
                                <CloseSign />
                            </span>
                        )}
                    </div>
                    <p className='newsx-help'>{t('preview_card')}</p>
                    <NoteCard note={card} />
                </aside>
            </div>
            <div className='newsx-savebar'>
                <p>
                    {t(`who.${now.place}`)}
                    {guests && now.place !== 'signin' && (now.signin || now.status) && ` ${t('who.guests')}`}
                </p>
                <Button isSecondary disabled={busy !== null} onClick={() => void area.list()}>
                    {t('cancel')}
                </Button>
                <Button isSecondary isLoading={busy === 'draft'} disabled={busy !== null} onClick={() => void save(false)}>
                    {t(note?.published ? 'withdraw' : 'save_draft')}
                </Button>
                <Button isLoading={busy === 'publish'} disabled={busy !== null} onClick={() => void save(true)}>
                    {t(note?.published ? 'save' : planned ? 'plan' : 'publish')}
                </Button>
            </div>
        </>
    );
}

function RemoveUpdate({ note, update }: { note: number; update: number }) {
    const { t, dir } = useWords();
    const client = useQueryClient();
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);

    return (
        <>
            <button type='button' className='newsx-link' onClick={() => setAsking(true)}>
                {t('remove')}
            </button>
            <Dialog open={asking} onClose={() => !busy && setAsking(false)} title={t('update.ask')}>
                <div ref={mark} dir={dir} className='newsx-root newsx-dialog'>
                    <p>{t('update.ask_more')}</p>
                    <div className='newsx-buttons'>
                        <Button isSecondary disabled={busy} onClick={() => setAsking(false)}>
                            {t('cancel')}
                        </Button>
                        <Button
                            color='red'
                            isLoading={busy}
                            onClick={async () => {
                                setBusy(true);
                                try {
                                    await http.delete(`${base}/desk/${note}/updates/${update}`);
                                    await client.invalidateQueries({ queryKey: ['newsx'] });
                                    setAsking(false);
                                } catch (cause) {
                                    toast.error(problems(cause, t)[''] ?? t('look_again'));
                                } finally {
                                    setBusy(false);
                                }
                            }}
                        >
                            {t('remove')}
                        </Button>
                    </div>
                </div>
            </Dialog>
        </>
    );
}

export default whenWorded(Editor);
