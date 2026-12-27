import { useState } from 'react';
import { Button, Dialog, http, TextArea, toast } from '@pterodactyl/sdk';
import { useQueryClient } from '@tanstack/react-query';
import { base, problems, type Step } from '../api';
import { Choice, Field, Tabs } from '../parts';
import { mark } from '../mark';
import { LANGUAGES, OWN_NAMES, side, useWords, type Language } from '../words';

const steps: Step[] = ['looking', 'found', 'watching', 'solved'];

export default function UpdateDialog({ id, onClose, onDone }: { id: number; onClose: () => void; onDone?: () => void }) {
    const { t, language, dir } = useWords();
    const client = useQueryClient();
    const [state, setState] = useState<Step>('looking');
    const [texts, setTexts] = useState<Partial<Record<Language, string>>>({});
    const [tab, setTab] = useState<Language>(language);
    const [wrong, setWrong] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);

    const send = async () => {
        setBusy(true);
        try {
            await http.post(`${base}/desk/${id}/updates`, { state, texts });
            await client.invalidateQueries({ queryKey: ['newsx'] });
            toast.success(t('update.sent'));
            onDone?.();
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
        <Dialog open onClose={() => !busy && onClose()} title={t('update.add')} preventExternalClose={busy || Object.values(texts).some((one) => one?.trim())}>
            <div ref={mark} dir={dir} className='newsx-root newsx-dialog'>
                <Choice name='newsx-step' label={t('update.state')} value={state} onChange={setState} options={steps.map((value) => ({ value, label: t(`step.${value}`) }))} />
                <LanguageTabs id='newsx-update' value={tab} onChange={setTab} filled={(one) => !!texts[one]?.trim()} />
                <Field id='newsx-update-text' label={t('update.text')} help={t('update.help')} error={wrong[`texts.${tab}`]}>
                    <TextArea id='newsx-update-text' rows={4} maxLength={5000} dir={side(tab)} lang={tab} value={texts[tab] ?? ''} onChange={(event) => setTexts({ ...texts, [tab]: event.target.value })} />
                </Field>
                <div className='newsx-buttons'>
                    <Button isSecondary disabled={busy} onClick={onClose}>
                        {t('cancel')}
                    </Button>
                    <Button isLoading={busy} onClick={() => void send()}>
                        {t('update.send')}
                    </Button>
                </div>
            </div>
        </Dialog>
    );
}

/** The seven languages. A dot says where something is written already. */
export function LanguageTabs({ id, value, onChange, filled }: { id: string; value: Language; onChange: (value: Language) => void; filled: (language: Language) => boolean }) {
    const { t } = useWords();

    return (
        <div id={`${id}-panel`} className='newsx-languages'>
            <Tabs
                id={id}
                label={t('edit_languages')}
                value={value}
                onChange={onChange}
                tabs={LANGUAGES.map((one) => ({
                    value: one,
                    label: (
                        <>
                            <bdi translate='no'>{OWN_NAMES[one]}</bdi>
                            {filled(one) && (
                                <>
                                    <span aria-hidden className='newsx-written' />
                                    <span className='newsx-hidden'>{t('written')}</span>
                                </>
                            )}
                        </>
                    ),
                }))}
            />
        </div>
    );
}
