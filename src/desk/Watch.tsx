import { useState } from 'react';
import { Button, Dialog, http, Input, Select, Switch, toast } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { adminBase, problems, settingsQuery, targetsQuery, type How, type Settings, type Target, type Thing, type Tried, type Watch as Kind } from '../api';
import { Dot } from '../NoteCard';
import { Choice, Field } from '../parts';
import { mark } from '../mark';
import { useWords, type Say } from '../words';

const kinds: Kind[] = ['web', 'tcp', 'java', 'bedrock', 'server'];
const hows: How[] = ['runs', 'java', 'bedrock', 'tcp'];

/** Why something does not count as an answer. */
export const why = (reason: string, t: Say) => (reason.startsWith('code:') ? t('reason.code', { code: reason.slice(5) }) : t(`reason.${reason}`));

/** Something new to watch, or another address for what is watched. "Try it now" asks once and keeps nothing. */
export default function Watch({ thing, onClose }: { thing?: Thing; onClose: () => void }) {
    const { t, dir } = useWords();
    const client = useQueryClient();
    const [kind, setKind] = useState<Kind>(thing && thing.kind !== 'node' ? thing.kind : 'web');
    const [target, setTarget] = useState<Target>({ how: 'runs', ...thing?.target });
    const [name, setName] = useState('');
    const [part, setPart] = useState('');
    const [server, setServer] = useState(thing?.kind === 'server' ? thing.thing : '');
    const [wrong, setWrong] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState<'try' | 'save' | null>(null);
    const [tried, setTried] = useState<Tried | null>(null);
    const change = (more: Partial<Target>) => (setTarget((old) => ({ ...old, ...more })), setTried(null));
    const number = (key: 'port' | 'expect', label: string, help?: string, placeholder?: string) => (
        <Field id={`newsx-watch-${key}`} label={label} help={help} error={wrong[key]}>
            <Input id={`newsx-watch-${key}`} inputMode='numeric' maxLength={5} dir='ltr' placeholder={placeholder} value={target[key] ?? ''} onChange={(event) => change({ [key]: Number(event.target.value.replace(/\D/g, '')) || null })} />
        </Field>
    );

    const send = async (how: 'try' | 'save') => {
        setBusy(how);
        const body = { ...target, kind, name, part };
        try {
            if (how === 'try') {
                setTried((await http.post<Tried>(`${adminBase}/checks/try`, body, { timeout: 40_000 })).data);
            } else {
                const { data } = thing ? await http.put<Settings>(`${adminBase}/checks/${thing.id}`, body) : await http.post<Settings>(`${adminBase}/checks`, body);
                client.setQueryData(settingsQuery.queryKey, data);
                toast.success(t('watch.saved'));
                onClose();
            }
            setWrong({});
        } catch (cause) {
            const found = problems(cause, t);
            setTried(null);
            setWrong(found);
            toast.error(found[''] ?? found.kind ?? t('look_again'));
        } finally {
            setBusy(null);
        }
    };

    return (
        <Dialog open onClose={() => !busy && onClose()} title={t(thing ? 'watch.edit' : 'watch.add')} preventExternalClose>
            <form
                ref={mark}
                dir={dir}
                className='newsx-root newsx-dialog'
                onSubmit={(event) => {
                    event.preventDefault();
                    void send('save');
                }}
            >
                {!thing && <Choice name='newsx-watch' label={t('watch.kind')} value={kind} onChange={(value) => (setKind(value), setTried(null), setWrong({}))} options={kinds.map((value) => ({ value, label: t(`watch.${value}`) }))} />}
                {kind === 'web' && (
                    <>
                        <Field id='newsx-watch-url' label={t('watch.url')} error={wrong.url}>
                            <Input id='newsx-watch-url' inputMode='url' maxLength={500} dir='ltr' placeholder='https://example.com' value={target.url ?? ''} onChange={(event) => change({ url: event.target.value })} />
                        </Field>
                        <div className='newsx-two'>
                            {number('expect', t('watch.expect'), t('watch.expect_help'), '200')}
                            <Field id='newsx-watch-word' label={t('watch.word')} help={t('watch.word_help')} error={wrong.word}>
                                <Input id='newsx-watch-word' maxLength={100} value={target.word ?? ''} onChange={(event) => change({ word: event.target.value })} />
                            </Field>
                        </div>
                    </>
                )}
                {kind === 'server' && (
                    <>
                        <ServerField value={target.server} name={server} onChange={(id, label) => (change({ server: id }), setServer(label), setName((old) => old || label))} error={wrong.server} />
                        <Field label={t('watch.how')} error={wrong.how}>
                            <Choice name='newsx-how' label={t('watch.how')} value={target.how ?? 'runs'} onChange={(how) => change({ how })} options={hows.map((value) => ({ value, label: t(`watch.how_${value}`) }))} />
                        </Field>
                        {target.how !== 'runs' && number('port', t('watch.port'), t('watch.port_server'))}
                    </>
                )}
                {kind !== 'web' && kind !== 'server' && (
                    <div className='newsx-two'>
                        <Field id='newsx-watch-host' label={t('watch.host')} error={wrong.host}>
                            <Input id='newsx-watch-host' maxLength={190} dir='ltr' placeholder='play.example.com' value={target.host ?? ''} onChange={(event) => change({ host: event.target.value })} />
                        </Field>
                        {number('port', t('watch.port'), kind === 'tcp' ? undefined : t(`watch.port_${kind}`))}
                    </div>
                )}
                {kind !== 'server' && <Switch id='newsx-watch-inside' checked={!!target.inside} label={t('watch.inside')} description={t('watch.inside_help')} onChange={(inside) => change({ inside })} />}
                {!thing && (
                    <div className='newsx-two'>
                        <Field id='newsx-watch-name' label={t('page.name')} error={wrong.name}>
                            <Input id='newsx-watch-name' maxLength={60} value={name} onChange={(event) => setName(event.target.value)} />
                        </Field>
                        <Field id='newsx-watch-group' label={t('page.group')} error={wrong.part}>
                            <Input id='newsx-watch-group' maxLength={60} list='newsx-groups' value={part} onChange={(event) => setPart(event.target.value)} />
                        </Field>
                    </div>
                )}
                {thing && wrong.name && (
                    <p role='alert' className='newsx-wrong'>
                        {wrong.name}
                    </p>
                )}
                <div role='status'>
                    {tried && (
                        <p className='newsx-meaning newsx-tried'>
                            <Dot tone={tried.good ? 'good' : 'trouble'} />
                            <span>{tried.good ? (tried.milliseconds === null ? t('watch.good') : t('watch.took', { ms: tried.milliseconds })) : t('watch.bad', { why: why(tried.reason ?? 'late', t) })}</span>
                        </p>
                    )}
                </div>
                <div className='newsx-buttons'>
                    <Button isSecondary disabled={!!busy} onClick={onClose}>
                        {t('cancel')}
                    </Button>
                    <Button isSecondary isLoading={busy === 'try'} disabled={!!busy} onClick={() => void send('try')}>
                        {t('watch.try')}
                    </Button>
                    <Button type='submit' isLoading={busy === 'save'} disabled={!!busy}>
                        {t('save')}
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

/** One game server, found by typing a part of its name. */
function ServerField({ value, name, onChange, error }: { value?: number; name: string; onChange: (id: number, name: string) => void; error?: string }) {
    const { t } = useWords();
    const [search, setSearch] = useState('');
    const { data } = useQuery(targetsQuery('servers', search));
    const found = data?.targets ?? [];
    const options = [...(value && !found.some((one) => one.id === value) ? [{ id: value, name }] : []), ...found];

    return (
        <Field id='newsx-watch-server' label={t('watch.which')} error={error}>
            <Input id='newsx-watch-server' type='search' placeholder={t('targets.search')} value={search} onChange={(event) => setSearch(event.target.value.trimStart())} />
            <Select
                id='newsx-watch-which'
                aria-label={t('watch.which')}
                value={value ?? ''}
                options={[{ value: '', label: found.length ? t('watch.which') : data?.short ? t('targets.short') : t('targets.none') }, ...options.map((one) => ({ value: one.id, label: one.name }))]}
                onChange={(id) => {
                    const one = options.find((row) => row.id === Number(id));
                    if (one) onChange(one.id, one.name);
                }}
            />
        </Field>
    );
}
