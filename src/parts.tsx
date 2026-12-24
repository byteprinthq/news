import type { ReactNode } from 'react';
import { Button, httpErrorToHuman, Label, Spinner } from '@pterodactyl/sdk';
import { useWords } from './words';

/** Loading, or what went wrong with a way to try again. */
export function Pending({ error, again }: { error: unknown; again: () => void }) {
    const { t } = useWords();

    return error ? (
        <div role='alert' className='newsx-problem'>
            <p>{httpErrorToHuman(error)}</p>
            <Button onClick={again}>{t('again')}</Button>
        </div>
    ) : (
        <div className='newsx-loading'>
            <Spinner centered />
        </div>
    );
}

/** A question with its field, its help and what is wrong with it. */
export function Field({ id, label, help, error, children }: { id?: string; label: string; help?: ReactNode; error?: string; children: ReactNode }) {
    return (
        <div className='newsx-field'>
            <Label as={id ? 'label' : 'span'} {...(id ? { htmlFor: id } : {})}>
                {label}
            </Label>
            {children}
            {error ? (
                <p role='alert' className='newsx-wrong'>
                    {error}
                </p>
            ) : (
                help && <p className='newsx-help'>{help}</p>
            )}
        </div>
    );
}

/** One of a few, each in sight. The chosen one has the border. */
export function Choice<T extends string>({ name, label, value, options, onChange, wide }: { name: string; label: string; value: T; options: { value: T; label: ReactNode; help?: string }[]; onChange: (value: T) => void; wide?: boolean }) {
    return (
        <div role='radiogroup' aria-label={label} className='newsx-choice' data-wide={wide || undefined}>
            {options.map((one) => (
                <label key={one.value} data-on={one.value === value || undefined}>
                    <input type='radio' name={name} className='newsx-hidden' checked={one.value === value} onChange={() => onChange(one.value)} />
                    <span className='newsx-choice-name'>{one.label}</span>
                    {one.help && <span className='newsx-help'>{one.help}</span>}
                </label>
            ))}
        </div>
    );
}

/** Tabs that work with the arrow keys, in both directions of reading. */
export function Tabs<T extends string>({ id, label, tabs, value, onChange }: { id: string; label: string; tabs: { value: T; label: ReactNode }[]; value: T; onChange: (value: T) => void }) {
    return (
        <div role='tablist' aria-label={label} className='newsx-tabs'>
            {tabs.map((one, n) => (
                <button
                    key={one.value}
                    type='button'
                    role='tab'
                    id={`${id}-${one.value}`}
                    aria-selected={one.value === value}
                    aria-controls={`${id}-panel`}
                    tabIndex={one.value === value ? 0 : -1}
                    onClick={() => onChange(one.value)}
                    onKeyDown={(event) => {
                        const step = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
                        if (!step) return;
                        const next = tabs[(n + (getComputedStyle(event.currentTarget).direction === 'rtl' ? -step : step) + tabs.length) % tabs.length]!.value;
                        onChange(next);
                        document.getElementById(`${id}-${next}`)?.focus();
                    }}
                >
                    {one.label}
                </button>
            ))}
        </div>
    );
}
