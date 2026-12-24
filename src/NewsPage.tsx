import { useEffect, useState } from 'react';
import { Button, http, httpErrorToHuman, PageContentBlock, PageHeading, Switch, toast } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { allQuery, base } from './api';
import { NoteCard } from './NoteCard';
import { Pending } from './parts';
import { useWords, whenWorded } from './words';

function NewsPage() {
    const { t, dir, language } = useWords();
    const client = useQueryClient();
    const [page, setPage] = useState(1);
    const { data, error, refetch, isPlaceholderData } = useQuery(allQuery(language, page));
    const [mail, setMail] = useState<boolean>();

    // Whoever opens this page has seen it. The marks "new" stay until the page is opened again.
    const ready = !!data;
    useEffect(() => {
        if (!ready) return;
        void http.post(`${base}/seen`).then(() => client.invalidateQueries({ queryKey: ['newsx', 'now'] }), () => undefined);
    }, [ready, client]);

    const wantsMail = mail ?? data?.mail ?? true;
    const change = async (next: boolean) => {
        setMail(next);
        try {
            await http.put(`${base}/mail`, { mail: next });
            toast.success(t(next ? 'mail_on' : 'mail_off'));
        } catch (cause) {
            setMail(!next);
            toast.error(httpErrorToHuman(cause));
        }
    };

    return (
        <PageContentBlock title={t('title')}>
            <div dir={dir} className='newsx-root newsx-page'>
                <PageHeading title={t('title')} description={t('about')} />
                {!data ? (
                    <Pending error={error} again={() => void refetch()} />
                ) : (
                    <>
                        <div className='newsx-tools'>
                            <div className='newsx-switch'>
                                <Switch id='newsx-mail' checked={wantsMail} label={t('mail')} onChange={(next) => void change(next)} />
                            </div>
                            {data.page && (
                                <a className='newsx-link' href={`${data.page}?lang=${language}`}>
                                    {t('status_page')}
                                </a>
                            )}
                        </div>
                        {data.notes.length === 0 ? (
                            <div className='newsx-empty'>
                                <p>{t('empty')}</p>
                                <p className='newsx-quiet'>{t('empty_more')}</p>
                            </div>
                        ) : (
                            <div className='newsx-list newsx-in' key={page} aria-busy={isPlaceholderData}>
                                {data.notes.map((note) => (
                                    <NoteCard key={note.id} note={note} unread={note.unread} />
                                ))}
                            </div>
                        )}
                        {(page > 1 || data.more) && (
                            <div className='newsx-pages'>
                                <Button isSecondary disabled={page === 1} onClick={() => setPage(page - 1)}>
                                    {t('newer')}
                                </Button>
                                <Button isSecondary disabled={!data.more} onClick={() => setPage(page + 1)}>
                                    {t('older')}
                                </Button>
                            </div>
                        )}
                    </>
                )}
            </div>
        </PageContentBlock>
    );
}

export default whenWorded(NewsPage);
