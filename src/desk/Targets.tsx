import { useState } from 'react';
import { Checkbox, Input, useDebouncedCallback } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { targetsQuery } from '../api';
import { Field } from '../parts';
import { useWords } from '../words';

/** Which nodes, eggs or servers. What is chosen stays on top, also when the search does not find it. */
export default function Targets({ kind, value, onChange, error }: { kind: 'nodes' | 'eggs' | 'servers' | 'people'; value: number[]; onChange: (value: number[]) => void; error?: string }) {
    const { t } = useWords();
    const [typed, setTyped] = useState('');
    const [search, setSearch] = useState('');
    // The order does not change under the finger: what was chosen when the list was opened stands first.
    const [first] = useState(value);
    const later = useDebouncedCallback((text: string) => setSearch(text), 250);
    const chosen = useQuery(targetsQuery(kind, '', first)).data?.targets ?? [];
    const { data, isError } = useQuery(targetsQuery(kind, search));
    const found = data?.targets;
    const rows = search ? (found ?? []) : [...chosen, ...(found ?? []).filter((one) => !first.includes(one.id))];

    return (
        <Field id='newsx-search' label={t('targets.which', { count: value.length })} error={error}>
            <Input
                id='newsx-search'
                type='search'
                placeholder={t('targets.search')}
                value={typed}
                onChange={(event) => {
                    setTyped(event.target.value);
                    later(event.target.value.trim());
                }}
            />
            <ul className='newsx-targets' aria-label={t(`place.${kind}`)}>
                {rows.map((one) => (
                    <li key={one.id}>
                        <label>
                            <Checkbox checked={value.includes(one.id)} onChange={(on: unknown) => onChange((typeof on === 'boolean' ? on : !value.includes(one.id)) ? [...value.filter((id) => id !== one.id), one.id] : value.filter((id) => id !== one.id))} />
                            <bdi>{one.name}</bdi>
                        </label>
                    </li>
                ))}
                {rows.length === 0 && <li className='newsx-quiet newsx-targets-none'>{isError ? t('look_again') : data?.short ? t('targets.short') : found ? t('targets.none') : '…'}</li>}
            </ul>
        </Field>
    );
}
