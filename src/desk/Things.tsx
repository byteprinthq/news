import { useState } from 'react';
import { Button, Dialog, http, Input, Switch, toast } from '@pterodactyl/sdk';
import { useQueryClient } from '@tanstack/react-query';
import { adminBase, problems, settingsQuery, type Settings, type Thing } from '../api';
import { Dot, Time } from '../NoteCard';
import { Field } from '../parts';
import { mark } from '../mark';
import { useWords } from '../words';
import Watch, { why } from './Watch';

const SOON = 14 * 86_400_000;
export const keyOf = (thing: Pick<Thing, 'id' | 'check'>) => `${thing.check ? 'check' : 'node'}-${thing.id}`;

/** What the server says now, with the order, names and groups that are not saved yet. */
export function merged(local: Thing[], fresh: Thing[]): Thing[] {
    const now = new Map(fresh.map((one) => [keyOf(one), one]));
    const known = new Set(local.map(keyOf));

    return [...local.flatMap((one) => (now.has(keyOf(one)) ? [{ ...now.get(keyOf(one))!, name: one.name, group: one.group, shown: one.shown }] : [])), ...fresh.filter((one) => !known.has(keyOf(one)))];
}

/** Everything the status page can show, in the order of the page. */
export default function Things({ things, on, wrong, onChange }: { things: Thing[]; on: boolean; wrong: Record<string, string>; onChange: (things: Thing[]) => void }) {
    const { t, dir } = useWords();
    const client = useQueryClient();
    const [watching, setWatching] = useState<Thing | true | null>(null);
    const [asking, setAsking] = useState<Thing | null>(null);
    const [busy, setBusy] = useState(false);
    const change = (n: number, more: Partial<Thing>) => onChange(things.map((one, m) => (m === n ? { ...one, ...more } : one)));
    const move = (n: number, by: number) => {
        const next = [...things];
        [next[n], next[n + by]] = [next[n + by]!, next[n]!];
        onChange(next);
    };
    const remove = async (thing: Thing) => {
        setBusy(true);
        try {
            client.setQueryData(settingsQuery.queryKey, (await http.delete<Settings>(`${adminBase}/checks/${thing.id}`)).data);
            setAsking(null);
        } catch (cause) {
            toast.error(problems(cause, t)[''] ?? t('look_again'));
        } finally {
            setBusy(false);
        }
    };

    return (
        <section className='newsx-part'>
            <h2>{t('page.nodes')}</h2>
            <p className='newsx-help'>
                {t('page.nodes_help')} {!on && t('page.off')}
            </p>
            <datalist id='newsx-groups'>
                {[...new Set(things.map((one) => one.group).filter(Boolean))].map((one) => (
                    <option key={one} value={one} />
                ))}
            </datalist>
            {things.length === 0 && <p>{t('page.no_nodes')}</p>}
            <ul className='newsx-nodes'>
                {things.map((one, n) => {
                    const key = keyOf(one);
                    const resting = one.reason === 'rests';

                    return (
                        <li key={key}>
                            <div className='newsx-node-name'>
                                <Switch id={`newsx-${key}`} checked={one.shown} label={one.check ? one.name || one.thing : one.thing} onChange={(shown) => change(n, { shown, name: shown && !one.name ? one.thing.replace(/\.[a-z]{2,}$/i, '') : one.name })} />
                                <p className='newsx-quiet'>
                                    {t(`watch.${one.kind}`)}
                                    {one.check && (
                                        <>
                                            {': '}
                                            <bdi className='newsx-where'>{one.thing}</bdi>
                                        </>
                                    )}
                                </p>
                                <p className='newsx-quiet newsx-meaning'>
                                    <Dot tone={resting || one.answers === null ? 'quiet' : one.answers ? 'good' : 'trouble'} />
                                    <span>{resting ? why('rests', t) : one.answers === null ? t('page.unknown') : one.answers ? t('page.answers') : one.reason ? t('watch.bad', { why: why(one.reason, t) }) : t('page.away')}</span>
                                </p>
                                {one.ends && (
                                    <p className={new Date(one.ends).getTime() - Date.now() < SOON ? 'newsx-wrong' : 'newsx-quiet'}>
                                        {t(new Date(one.ends).getTime() - Date.now() < SOON ? 'watch.cert_soon' : 'watch.cert')} <Time at={one.ends} />
                                    </p>
                                )}
                            </div>
                            <div className='newsx-two'>
                                <Field id={`newsx-name-${key}`} label={t('page.name')} error={wrong[`things.${n}.name`]}>
                                    <Input id={`newsx-name-${key}`} maxLength={60} value={one.name} onChange={(event) => change(n, { name: event.target.value })} />
                                </Field>
                                <Field id={`newsx-group-${key}`} label={t('page.group')} error={wrong[`things.${n}.group`]}>
                                    <Input id={`newsx-group-${key}`} maxLength={60} list='newsx-groups' value={one.group} onChange={(event) => change(n, { group: event.target.value })} />
                                </Field>
                            </div>
                            <div className='newsx-order'>
                                {things.length > 1 && (
                                    <>
                                        <button type='button' className='newsx-link' disabled={n === 0} aria-label={t('page.up_one', { name: one.name || one.thing })} onClick={() => move(n, -1)}>
                                            {t('page.up')}
                                        </button>
                                        <button type='button' className='newsx-link' disabled={n === things.length - 1} aria-label={t('page.down_one', { name: one.name || one.thing })} onClick={() => move(n, 1)}>
                                            {t('page.down')}
                                        </button>
                                    </>
                                )}
                                {one.check && (
                                    <>
                                        <button type='button' className='newsx-link' aria-label={t('watch.edit_one', { name: one.name })} onClick={() => setWatching(one)}>
                                            {t('edit')}
                                        </button>
                                        <button type='button' className='newsx-link' aria-label={t('texts.remove_one', { name: one.name })} onClick={() => setAsking(one)}>
                                            {t('remove')}
                                        </button>
                                    </>
                                )}
                            </div>
                        </li>
                    );
                })}
            </ul>
            <div>
                <Button isSecondary onClick={() => setWatching(true)}>
                    {t('watch.add')}
                </Button>
                <p className='newsx-help newsx-under'>{t('watch.about')}</p>
            </div>
            {watching && <Watch thing={watching === true ? undefined : watching} onClose={() => setWatching(null)} />}
            <Dialog open={asking !== null} onClose={() => !busy && setAsking(null)} title={t('watch.ask', { name: asking?.name ?? '' })}>
                <div ref={mark} dir={dir} className='newsx-root newsx-dialog'>
                    <p>{t('watch.ask_more')}</p>
                    <div className='newsx-buttons'>
                        <Button isSecondary disabled={busy} onClick={() => setAsking(null)}>
                            {t('cancel')}
                        </Button>
                        <Button color='red' isLoading={busy} onClick={() => asking && void remove(asking)}>
                            {t('remove')}
                        </Button>
                    </div>
                </div>
            </Dialog>
        </section>
    );
}
