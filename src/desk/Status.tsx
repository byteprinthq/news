import { useState } from 'react';
import { CopyOnClick, Switch, TextArea } from '@pterodactyl/sdk';
import { adminBase, type Settings } from '../api';
import { Field } from '../parts';
import { side, useWords, type Language } from '../words';
import { Embed, GuestsPart } from './Embed';
import { SaveBar, useSave } from './SaveBar';
import Things, { merged } from './Things';
import { LanguageTabs } from './UpdateDialog';

/** The page for guests: on or off, a sentence of the owner, what it shows under which names, the parts for other websites, and letters. */
export default function StatusForm({ settings, dirty, onDirty }: { settings: Settings; dirty: boolean; onDirty: (dirty: boolean) => void }) {
    const { t, language } = useWords();
    const [options, setOptions] = useState(settings.options);
    const [things, setThings] = useState(settings.things);
    const [tab, setTab] = useState<Language>(language);
    const { wrong, busy, save, clear } = useSave(onDirty);
    const set = (more: Partial<typeof options>) => (setOptions({ ...options, ...more }), onDirty(true));
    // Something was added, changed or taken away while names and order here may still wait to be saved.
    const [seen, setSeen] = useState(settings.things);
    if (seen !== settings.things) {
        setSeen(settings.things);
        setThings(dirty ? merged(things, settings.things) : settings.things);
    }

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
            <Things things={things} on={settings.options.page} wrong={wrong} onChange={(next) => (setThings(next), onDirty(true))} />
            <Embed settings={settings} options={options} onChange={set} wrong={wrong} />
            <GuestsPart settings={settings} options={options} onChange={set} />
            <SaveBar
                shown={dirty}
                busy={busy}
                onUndo={() => (setOptions(settings.options), setThings(settings.things), clear(), onDirty(false))}
                onSave={() => void save([`${adminBase}/things`, { things: things.map(({ id, check, name, group, shown }) => ({ id, check, name, group, shown })) }], [`${adminBase}/options`, options])}
            />
        </div>
    );
}
