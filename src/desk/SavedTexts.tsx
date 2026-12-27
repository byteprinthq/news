import { useState } from 'react';
import { Button, Dialog, http, Input, Switch, toast } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { base, problems, savedQuery, type Draft, type Saved } from '../api';
import { Dot } from '../NoteCard';
import { Field, Pending } from '../parts';
import { mark } from '../mark';
import { side, useWords } from '../words';

/** Texts to use again: choose one, or keep the one that is written here. */
export default function SavedTexts({ draft, written, onUse }: { draft: Draft; written: boolean; onUse: (saved: Saved) => void }) {
    const { t } = useWords();
    const [open, setOpen] = useState<'use' | 'keep' | null>(null);

    return (
        <div className='newsx-buttons'>
            <Button isSecondary size='small' onClick={() => setOpen('use')}>
                {t('texts.title')}
            </Button>
            {written && (
                <Button isSecondary size='small' onClick={() => setOpen('keep')}>
                    {t('texts.keep')}
                </Button>
            )}
            {open === 'use' && <Use written={written} onClose={() => setOpen(null)} onUse={onUse} />}
            {open === 'keep' && <Keep draft={draft} onClose={() => setOpen(null)} />}
        </div>
    );
}

function Use({ written, onClose, onUse }: { written: boolean; onClose: () => void; onUse: (saved: Saved) => void }) {
    const { t, dir, language } = useWords();
    const client = useQueryClient();
    const { data, error, refetch } = useQuery(savedQuery);
    const [busy, setBusy] = useState(0);
    const remove = async (id: number) => {
        setBusy(id);
        try {
            await http.delete(`${base}/desk/texts/${id}`);
            client.setQueryData(savedQuery.queryKey, (old) => old?.filter((one) => one.id !== id));
        } catch (cause) {
            toast.error(problems(cause, t)[''] ?? t('look_again'));
        } finally {
            setBusy(0);
        }
    };

    return (
        <Dialog open onClose={onClose} title={t('texts.title')}>
            <div ref={mark} dir={dir} className='newsx-root newsx-dialog'>
                <p className='newsx-help'>
                    {t('texts.about')} {written && t('texts.replace')}
                </p>
                {!data ? (
                    <Pending error={error} again={() => void refetch()} />
                ) : data.length === 0 ? (
                    <p>{t('texts.none')}</p>
                ) : (
                    <ul className='newsx-saved'>
                        {data.map((one) => {
                            const words = one.texts[language]?.title ? language : one.main;

                            return (
                                <li key={one.id}>
                                    <div>
                                        <p className='newsx-meaning'>
                                            <Dot tone={one.kind} />
                                            <bdi className='newsx-saved-name'>{one.name}</bdi>
                                        </p>
                                        <p className='newsx-quiet' lang={words} dir={side(words)}>
                                            {one.texts[words]?.title}
                                        </p>
                                    </div>
                                    <div className='newsx-buttons'>
                                        {one.mine && (
                                            <button type='button' className='newsx-link' disabled={busy === one.id} aria-label={t('texts.remove_one', { name: one.name })} onClick={() => void remove(one.id)}>
                                                {t('remove')}
                                            </button>
                                        )}
                                        <Button
                                            size='small'
                                            isSecondary
                                            onClick={() => {
                                                onUse(one);
                                                toast.success(t('texts.used'));
                                                onClose();
                                            }}
                                        >
                                            {t('texts.use')}
                                        </Button>
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </div>
        </Dialog>
    );
}

function Keep({ draft, onClose }: { draft: Draft; onClose: () => void }) {
    const { t, dir, language } = useWords();
    const client = useQueryClient();
    const [name, setName] = useState(draft.texts[language]?.title ?? draft.texts[draft.main]?.title ?? '');
    const [shared, setShared] = useState(true);
    const [wrong, setWrong] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const save = async () => {
        setBusy(true);
        const minutes = draft.kind === 'work' && draft.starts_at && draft.ends_at ? Math.round((new Date(draft.ends_at).getTime() - new Date(draft.starts_at).getTime()) / 60_000) : 0;
        try {
            const { data } = await http.post<{ texts: Saved[] }>(`${base}/desk/texts`, { name, shared, kind: draft.kind, main: draft.main, texts: draft.texts, link: draft.link?.trim() || null, tags: draft.tags, minutes: minutes > 0 ? minutes : null, ahead: draft.ahead });
            client.setQueryData(savedQuery.queryKey, data.texts);
            toast.success(t('texts.kept'));
            onClose();
        } catch (cause) {
            const found = problems(cause, t);
            setWrong(found);
            toast.error(found[''] ?? t('look_again'));
        } finally {
            setBusy(false);
        }
    };

    return (
        <Dialog open onClose={() => !busy && onClose()} title={t('texts.keep')}>
            <form
                ref={mark}
                dir={dir}
                className='newsx-root newsx-dialog'
                onSubmit={(event) => {
                    event.preventDefault();
                    // The page behind is a form of its own.
                    event.stopPropagation();
                    void save();
                }}
            >
                <Field id='newsx-text-name' label={t('texts.name')} help={t('texts.keep_about')} error={wrong.name}>
                    <Input id='newsx-text-name' maxLength={80} value={name} onChange={(event) => setName(event.target.value)} />
                </Field>
                <Switch id='newsx-text-shared' checked={shared} label={t('texts.shared')} onChange={setShared} />
                <div className='newsx-buttons'>
                    <Button isSecondary disabled={busy} onClick={onClose}>
                        {t('cancel')}
                    </Button>
                    <Button type='submit' isLoading={busy} disabled={!name.trim()}>
                        {t('save')}
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}
