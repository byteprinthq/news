import { useState } from 'react';
import { Button, http, toast } from '@pterodactyl/sdk';
import { useQueryClient } from '@tanstack/react-query';
import { problems, settingsQuery, type Settings } from '../api';
import { useWords } from '../words';

/** Saves and says what does not fit. */
export function useSave(onDirty: (dirty: boolean) => void) {
    const { t } = useWords();
    const client = useQueryClient();
    const [wrong, setWrong] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const save = async (...all: [string, object][]) => {
        setBusy(true);
        try {
            for (const [url, body] of all) client.setQueryData(settingsQuery.queryKey, (await http.put<Settings>(url, body)).data);
            setWrong({});
            onDirty(false);
            toast.success(t('saved'));
            // Where the line stands shows at once.
            void client.invalidateQueries({ queryKey: ['newsx', 'now'] });
        } catch (cause) {
            const found = problems(cause, t);
            setWrong(found);
            toast.error(found[''] ?? t('look_again'));
        } finally {
            setBusy(false);
        }
    };

    return { wrong, busy, save, clear: () => setWrong({}) };
}

/** Stays in sight while there is something to save. */
export function SaveBar({ shown, busy, onSave, onUndo }: { shown: boolean; busy: boolean; onSave: () => void; onUndo: () => void }) {
    const { t } = useWords();

    return shown ? (
        <div className='newsx-savebar newsx-in'>
            <p>{t('unsaved')}</p>
            <Button isSecondary disabled={busy} onClick={onUndo}>
                {t('undo')}
            </Button>
            <Button isLoading={busy} onClick={onSave}>
                {t('save')}
            </Button>
        </div>
    ) : null;
}
