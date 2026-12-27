import { useState } from 'react';
import { CopyOnClick, Input, Select, Switch, TextArea, Button, Dialog, http, toast } from '@pterodactyl/sdk';
import { useQueryClient } from '@tanstack/react-query';
import { adminBase, problems, settingsQuery, type Options, type Settings } from '../api';
import { Field, Tabs } from '../parts';
import { mark } from '../mark';
import { LANGUAGES, OWN_NAMES, useWords } from '../words';

const quoted = (text: string) => text.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');

/** The badge and the box for another website, with the code to copy, and who may show the box. */
export function Embed({ settings, options, onChange, wrong }: { settings: Settings; options: Options; onChange: (more: Partial<Options>) => void; wrong: Record<string, string> }) {
    const { t } = useWords();
    const [what, setWhat] = useState<'badge' | 'box'>('badge');
    const [language, setLanguage] = useState('');
    const [theme, setTheme] = useState('auto');
    const asked = new URLSearchParams({ ...(theme === 'auto' ? {} : { theme }), ...(language ? { lang: language } : {}) }).toString();
    const from = `${settings.address}/${what === 'badge' ? 'badge.svg' : 'box'}${asked && `?${asked}`}`;
    const code =
        what === 'badge'
            ? `<a href="${quoted(settings.options.home || settings.address)}"><img src="${quoted(from)}" alt="${quoted(t('embed.badge_alt'))}" height="32"></a>`
            : `<iframe src="${quoted(from)}" title="${quoted(t('embed.badge_alt'))}" width="100%" height="400" loading="lazy" style="border:0;border-radius:12px;max-width:420px"></iframe>`;
    const site = Object.entries(wrong).find(([key]) => key.startsWith('sites'))?.[1];

    return (
        <section className='newsx-part'>
            <h2>{t('embed.title')}</h2>
            <p className='newsx-help'>{t(settings.options.page ? 'embed.about' : 'embed.save_first')}</p>
            {settings.options.page && (
                <>
                    <Tabs id='newsx-embed' label={t('embed.title')} value={what} onChange={setWhat} tabs={[{ value: 'badge', label: t('embed.badge') }, { value: 'box', label: t('embed.box') }]} />
                    <div role='tabpanel' id='newsx-embed-panel' aria-labelledby={`newsx-embed-${what}`} className='newsx-part'>
                        <div className='newsx-two'>
                            <Field id='newsx-embed-language' label={t('embed.language')}>
                                <Select id='newsx-embed-language' value={language} onChange={(value) => setLanguage(String(value))} options={[{ value: '', label: t('embed.theirs') }, ...LANGUAGES.map((one) => ({ value: one, label: OWN_NAMES[one] }))]} />
                            </Field>
                            <Field id='newsx-embed-look' label={t('embed.look')}>
                                <Select id='newsx-embed-look' value={theme} onChange={(value) => setTheme(String(value))} options={['auto', 'light', 'dark'].map((one) => ({ value: one, label: t(`embed.${one}`) }))} />
                            </Field>
                        </div>
                        <div className='newsx-embed'>{what === 'badge' ? <img key={from} src={from} alt={t('embed.badge_alt')} height={32} /> : <iframe key={from} src={from} title={t('embed.badge_alt')} height={400} />}</div>
                        <div className='newsx-code'>
                            <code dir='ltr'>{code}</code>
                            <CopyOnClick text={code}>
                                <button type='button' className='newsx-link'>
                                    {t('embed.copy')}
                                </button>
                            </CopyOnClick>
                        </div>
                    </div>
                </>
            )}
            <Field id='newsx-sites' label={t('embed.sites')} help={t('embed.sites_help')} error={site}>
                <TextArea id='newsx-sites' rows={3} dir='ltr' value={options.sites.join('\n')} onChange={(event) => onChange({ sites: event.target.value.split('\n') })} />
            </Field>
            <Field id='newsx-home' label={t('embed.home')} help={t('embed.home_help')} error={wrong.home}>
                <Input id='newsx-home' inputMode='url' maxLength={200} dir='ltr' placeholder='https://status.example.com' value={options.home} onChange={(event) => onChange({ home: event.target.value })} />
            </Field>
        </section>
    );
}

/** Letters for guests: whether they may ask, how many did, and taking somebody out. */
export function GuestsPart({ settings, options, onChange }: { settings: Settings; options: Options; onChange: (more: Partial<Options>) => void }) {
    const { t, dir } = useWords();
    const client = useQueryClient();
    const [email, setEmail] = useState('');
    const [wrong, setWrong] = useState<string>();
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);
    const forget = async (body: { email: string } | { all: true }) => {
        setBusy(true);
        try {
            client.setQueryData(settingsQuery.queryKey, (await http.delete<Settings>(`${adminBase}/guests`, { data: body })).data);
            setEmail('');
            setWrong(undefined);
            setAsking(false);
            toast.success(t('guests.gone'));
        } catch (cause) {
            const found = problems(cause, t);
            setWrong(found.email);
            toast.error(found.email ?? found[''] ?? t('look_again'));
        } finally {
            setBusy(false);
        }
    };

    return (
        <section className='newsx-part'>
            <h2>{t('guests.title')}</h2>
            <Switch id='newsx-guests' checked={options.guests} label={t('guests.on')} description={t('guests.on_help')} onChange={(guests) => onChange({ guests })} />
            {settings.guests > 0 && (
                <>
                    <p>{t('guests.count', { count: settings.guests })}</p>
                    <div className='newsx-add'>
                        <Field id='newsx-guest' label={t('guests.email')} error={wrong}>
                            <Input id='newsx-guest' type='email' dir='ltr' maxLength={191} value={email} onChange={(event) => setEmail(event.target.value)} />
                        </Field>
                        <Button isSecondary disabled={busy || !email.trim()} onClick={() => void forget({ email: email.trim() })}>
                            {t('guests.forget')}
                        </Button>
                    </div>
                    <button type='button' className='newsx-link' onClick={() => setAsking(true)}>
                        {t('guests.all')}
                    </button>
                </>
            )}
            <Dialog open={asking} onClose={() => !busy && setAsking(false)} title={t('guests.ask')}>
                <div ref={mark} dir={dir} className='newsx-root newsx-dialog'>
                    <p>{t('guests.ask_more')}</p>
                    <div className='newsx-buttons'>
                        <Button isSecondary disabled={busy} onClick={() => setAsking(false)}>
                            {t('cancel')}
                        </Button>
                        <Button color='red' isLoading={busy} onClick={() => void forget({ all: true })}>
                            {t('guests.all')}
                        </Button>
                    </div>
                </div>
            </Dialog>
        </section>
    );
}
