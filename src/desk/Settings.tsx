import { useState } from 'react';
import { Button, http, Input, NumberInput, toast } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { adminBase, problems, writersQuery, type Options, type Settings } from '../api';
import { Choice, Field, Pending } from '../parts';
import { useWords } from '../words';
import { SaveBar, useSave } from './SaveBar';

export default function SettingsForm({ settings, dirty, onDirty }: { settings: Settings; dirty: boolean; onDirty: (dirty: boolean) => void }) {
    const { t } = useWords();
    const [options, setOptions] = useState(settings.options);
    const { wrong, busy, save, clear } = useSave(onDirty);
    const set = (more: Partial<Options>) => (setOptions({ ...options, ...more }), onDirty(true));
    const few = <K extends 'line' | 'auto'>(key: K, values: Options[K][]) => (
        <Choice wide name={`newsx-${key}`} label={t(`opt.${key}`)} value={options[key]} onChange={(value) => set({ [key]: value })} options={values.map((value) => ({ value, label: t(`opt.${key}_${value}`), help: t(`opt.${key}_${value}_help`) }))} />
    );

    return (
        <div className='newsx-form'>
            <section className='newsx-part'>
                <h2>{t('opt.line')}</h2>
                {few('line', ['top', 'bottom'])}
            </section>
            <section className='newsx-part'>
                <h2>{t('opt.auto')}</h2>
                {few('auto', ['draft', 'publish', 'off'])}
                {options.auto !== 'off' && (
                    <Field id='newsx-after' label={t('opt.after')} help={t('opt.after_help')} error={wrong.after}>
                        <NumberInput id='newsx-after' min={2} max={60} value={options.after} onValueChange={(after) => set({ after: after ?? 5 })} />
                    </Field>
                )}
            </section>
            <section className='newsx-part'>
                <h2>{t('opt.mail')}</h2>
                <Field id='newsx-pace' label={t('opt.pace')} help={t('opt.pace_help')} error={wrong.pace}>
                    <NumberInput id='newsx-pace' min={1} max={500} value={options.pace} onValueChange={(pace) => set({ pace: pace ?? 30 })} />
                </Field>
            </section>
            <Writers />
            <SaveBar shown={dirty} busy={busy} onUndo={() => (setOptions(settings.options), clear(), onDirty(false))} onSave={() => void save([`${adminBase}/options`, options])} />
        </div>
    );
}

function Writers() {
    const { t } = useWords();
    const client = useQueryClient();
    const { data, error, refetch } = useQuery(writersQuery);
    const [who, setWho] = useState('');
    const [wrong, setWrong] = useState('');
    const [busy, setBusy] = useState(false);
    const act = async (job: () => Promise<unknown>, said: string) => {
        setBusy(true);
        setWrong('');
        try {
            await job();
            await client.invalidateQueries({ queryKey: writersQuery.queryKey });
            toast.success(said);
            setWho('');
        } catch (cause) {
            const found = problems(cause, t);
            setWrong(found.who ?? found[''] ?? '');
        } finally {
            setBusy(false);
        }
    };

    return (
        <section className='newsx-part'>
            <h2>{t('writers.title')}</h2>
            <p className='newsx-help'>{t('writers.about')}</p>
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : data.length === 0 ? (
                <p>{t('writers.none')}</p>
            ) : (
                <ul className='newsx-people'>
                    {data.map((one) => (
                        <li key={one.id}>
                            <span>
                                <bdi>{one.username}</bdi> <bdi className='newsx-quiet'>{one.email}</bdi>
                            </span>
                            <button type='button' className='newsx-link' disabled={busy} aria-label={t('writers.remove_one', { name: one.username })} onClick={() => void act(() => http.delete(`${adminBase}/writers/${one.id}`), t('writers.removed'))}>
                                {t('remove')}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <form
                className='newsx-add'
                onSubmit={(event) => {
                    event.preventDefault();
                    if (who.trim()) void act(() => http.post(`${adminBase}/writers`, { who: who.trim() }), t('writers.added'));
                }}
            >
                <Field id='newsx-who' label={t('writers.who')} error={wrong}>
                    <Input id='newsx-who' autoComplete='off' value={who} onChange={(event) => setWho(event.target.value)} />
                </Field>
                <Button type='submit' isSecondary isLoading={busy} disabled={!who.trim()}>
                    {t('writers.add')}
                </Button>
            </form>
        </section>
    );
}
