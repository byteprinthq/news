import { useState } from 'react';
import { CopyOnClick, Input, Switch, TextArea } from '@pterodactyl/sdk';
import { adminBase, type Settings } from '../api';
import { Dot } from '../NoteCard';
import { Field } from '../parts';
import { side, useWords, type Language } from '../words';
import { SaveBar, useSave } from './SaveBar';
import { LanguageTabs } from './UpdateDialog';

/** The page for guests: on or off, a sentence of the owner, and which nodes under which names. */
export default function StatusForm({ settings, dirty, onDirty }: { settings: Settings; dirty: boolean; onDirty: (dirty: boolean) => void }) {
    const { t, language } = useWords();
    const [options, setOptions] = useState(settings.options);
    const [nodes, setNodes] = useState(settings.nodes);
    const [tab, setTab] = useState<Language>(language);
    const { wrong, busy, save, clear } = useSave(onDirty);
    const change = (n: number, more: Partial<(typeof nodes)[number]>) => {
        setNodes(nodes.map((one, m) => (m === n ? { ...one, ...more } : one)));
        onDirty(true);
    };
    const move = (n: number, by: number) => {
        const next = [...nodes];
        [next[n], next[n + by]] = [next[n + by]!, next[n]!];
        setNodes(next);
        onDirty(true);
    };

    return (
        <div className='newsx-form'>
            <section className='newsx-part'>
                <Switch id='newsx-page' checked={options.page} label={t('page.on')} description={t(options.page ? 'page.on_now' : 'page.on_help')} onChange={(page) => (setOptions({ ...options, page }), onDirty(true))} />
                <p className='newsx-address'>
                    <span>{t('page.address')}</span>{' '}
                    {settings.options.page ? (
                        <a className='newsx-link' href={settings.address} target='_blank' rel='noopener'>
                            <bdi>{settings.address}</bdi>
                        </a>
                    ) : (
                        <CopyOnClick text={settings.address}>
                            <bdi>{settings.address}</bdi>
                        </CopyOnClick>
                    )}
                </p>
                <LanguageTabs id='newsx-intro' value={tab} onChange={setTab} filled={(one) => !!options.intro[one]?.trim()} />
                <Field id='newsx-intro-text' label={t('page.intro')} help={t('page.intro_help')} error={wrong[`intro.${tab}`]}>
                    <TextArea id='newsx-intro-text' rows={2} maxLength={500} dir={side(tab)} lang={tab} value={options.intro[tab] ?? ''} onChange={(event) => (setOptions({ ...options, intro: { ...options.intro, [tab]: event.target.value } }), onDirty(true))} />
                </Field>
            </section>
            <section className='newsx-part'>
                <h2>{t('page.nodes')}</h2>
                <p className='newsx-help'>{t('page.nodes_help')}</p>
                {nodes.length === 0 && <p>{t('page.no_nodes')}</p>}
                <ul className='newsx-nodes'>
                    {nodes.map((node, n) => (
                        <li key={node.id}>
                            <div className='newsx-node-name'>
                                <Switch id={`newsx-node-${node.id}`} checked={node.shown} label={node.node} onChange={(shown) => change(n, { shown, name: shown && !node.name ? node.node.replace(/\.[a-z]{2,}$/i, '') : node.name })} />
                                <p className='newsx-quiet newsx-meaning'>
                                    <Dot tone={node.answers === null ? 'quiet' : node.answers ? 'good' : 'trouble'} />
                                    {t(node.answers === null ? 'page.unknown' : node.answers ? 'page.answers' : 'page.away')}
                                </p>
                            </div>
                            <Field id={`newsx-name-${node.id}`} label={t('page.name')} error={wrong[`nodes.${n}.name`]}>
                                <Input id={`newsx-name-${node.id}`} maxLength={60} value={node.name} onChange={(event) => change(n, { name: event.target.value })} />
                            </Field>
                            {nodes.length > 1 && (
                                <div className='newsx-order'>
                                    <button type='button' className='newsx-link' disabled={n === 0} aria-label={t('page.up_one', { name: node.node })} onClick={() => move(n, -1)}>
                                        {t('page.up')}
                                    </button>
                                    <button type='button' className='newsx-link' disabled={n === nodes.length - 1} aria-label={t('page.down_one', { name: node.node })} onClick={() => move(n, 1)}>
                                        {t('page.down')}
                                    </button>
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            </section>
            <SaveBar
                shown={dirty}
                busy={busy}
                onUndo={() => (setOptions(settings.options), setNodes(settings.nodes), clear(), onDirty(false))}
                onSave={() => void save([`${adminBase}/nodes`, { nodes: nodes.map(({ id, name, shown }) => ({ id, name, shown })) }], [`${adminBase}/options`, options])}
            />
        </div>
    );
}
