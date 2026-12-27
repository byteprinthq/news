import { useState } from 'react';
import { Button, Input } from '@pterodactyl/sdk';
import { TAGS } from '../api';
import { Field } from '../parts';
import { useWords } from '../words';

const MOST = 3;
const known = (tag: string) => (TAGS as readonly string[]).includes(tag);

/** Up to three words beside the title: ours, which every language has, or one of the writer. */
export default function Tags({ value, onChange, error }: { value: string[]; onChange: (tags: string[]) => void; error?: string }) {
    const { t } = useWords();
    const [own, setOwn] = useState('');
    const full = value.length >= MOST;
    const turn = (tag: string) => onChange(value.includes(tag) ? value.filter((one) => one !== tag) : [...value, tag]);
    const add = () => {
        const word = own.trim();
        if (word && !full && !value.includes(word)) onChange([...value, word]);
        setOwn('');
    };

    return (
        <div className='newsx-field'>
            <Field id='newsx-own-tag' label={t('set.tags')} help={t('set.tags_help')} error={error}>
                <div className='newsx-chips' role='group' aria-label={t('set.tags')}>
                    {[...TAGS, ...value.filter((tag) => !known(tag))].map((tag) => (
                        <button key={tag} type='button' aria-pressed={value.includes(tag)} disabled={full && !value.includes(tag)} onClick={() => turn(tag)}>
                            <bdi>{known(tag) ? t(`tag.${tag}`) : tag}</bdi>
                        </button>
                    ))}
                </div>
                <div className='newsx-add'>
                    <Input
                        id='newsx-own-tag'
                        maxLength={30}
                        disabled={full}
                        placeholder={t('set.own_tag')}
                        aria-label={t('set.own_tag')}
                        value={own}
                        onChange={(event) => setOwn(event.target.value)}
                        onKeyDown={(event) => {
                            if (event.key !== 'Enter') return;
                            event.preventDefault();
                            add();
                        }}
                    />
                    <Button isSecondary disabled={full || !own.trim()} onClick={add}>
                        {t('set.tag_add')}
                    </Button>
                </div>
            </Field>
        </div>
    );
}
