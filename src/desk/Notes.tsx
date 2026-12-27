import { useState } from 'react';
import { Button, Dialog, http, httpErrorToHuman, toast } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { base, deskQuery, type Row } from '../api';
import { Countdown } from '../Countdown';
import { Dot, Labels, Span, Time, tone } from '../NoteCard';
import { Pending, Tabs } from '../parts';
import { mark } from '../mark';
import { side, useWords } from '../words';
import { useArea } from './area';
import UpdateDialog from './UpdateDialog';

/** Everything written: drafts first, then what people see now, then what is planned. */
export default function Notes() {
    const { t, language } = useWords();
    const area = useArea();
    const [view, setView] = useState<'open' | 'over'>('open');
    const [page, setPage] = useState(1);
    const { data, error, refetch } = useQuery(deskQuery(view, page, language));

    return (
        <div className='newsx-desk'>
            <div className='newsx-tools'>
                <Tabs id='newsx-view' label={t('desk.title')} tabs={[{ value: 'open' as const, label: t('desk.open') }, { value: 'over' as const, label: t('desk.over') }]} value={view} onChange={(next) => (setView(next), setPage(1))} />
                <Button onClick={() => void area.note('new')}>{t('desk.new')}</Button>
            </div>
            <div role='tabpanel' id='newsx-view-panel' aria-labelledby={`newsx-view-${view}`}>
                {!data ? (
                    <Pending error={error} again={() => void refetch()} />
                ) : data.notes.length === 0 ? (
                    <div className='newsx-empty'>
                        <p>{t(view === 'open' ? 'desk.empty' : 'desk.empty_over')}</p>
                        {view === 'open' && <p className='newsx-quiet'>{t('desk.empty_more')}</p>}
                    </div>
                ) : (
                    <ul className='newsx-rows'>
                        {data.notes.map((row) => (
                            <NoteRow key={row.id} row={row} />
                        ))}
                    </ul>
                )}
                {data && data.total > data.per_page && (
                    <div className='newsx-pages'>
                        <Button isSecondary disabled={page === 1} onClick={() => setPage(page - 1)}>
                            {t('newer')}
                        </Button>
                        <Button isSecondary disabled={page * data.per_page >= data.total} onClick={() => setPage(page + 1)}>
                            {t('older')}
                        </Button>
                    </div>
                )}
            </div>
        </div>
    );
}

function NoteRow({ row }: { row: Row }) {
    const { t, language, dir } = useWords();
    const comma = language === 'ar' ? '، ' : language === 'zh-Hans' ? '，' : ', ';
    const area = useArea();
    const client = useQueryClient();
    const [asking, setAsking] = useState<'end' | 'remove' | null>(null);
    const [telling, setTelling] = useState(false);
    const [busy, setBusy] = useState(false);
    const many = row.place === 'nodes' || row.place === 'eggs' || row.place === 'servers' || row.place === 'people';

    const act = async () => {
        setBusy(true);
        try {
            if (asking === 'end') await http.post(`${base}/desk/${row.id}/end`);
            else await http.delete(`${base}/desk/${row.id}`);
            toast.success(t(asking === 'end' ? 'desk.ended' : 'desk.removed'));
            setAsking(null);
            await client.invalidateQueries({ queryKey: ['newsx'] });
        } catch (cause) {
            toast.error(httpErrorToHuman(cause));
        } finally {
            setBusy(false);
        }
    };

    return (
        <li className='newsx-row'>
            <div className='newsx-row-main'>
                <p className='newsx-meaning'>
                    <Dot tone={row.state === 'draft' ? 'quiet' : tone({ kind: row.kind, solved: row.solved, over: row.state === 'over' })} />
                    <span>{t(`state.${row.state}`)}</span>
                    <Labels tags={row.tags} />
                    {row.auto && <span className='newsx-quiet'>{t('desk.auto')}</span>}
                    {row.auto && row.state === 'draft' && (row.solved || row.unused) && <span className='newsx-quiet'>{t(row.solved ? 'desk.auto_back' : 'desk.auto_unused')}</span>}
                </p>
                <button type='button' className='newsx-row-title' lang={row.language} dir={side(row.language)} onClick={() => void area.note(row.id)}>
                    {row.title}
                </button>
                <dl className='newsx-facts'>
                    <div>
                        <dt>{t('desk.kind')}</dt>
                        <dd>{t(row.solved ? 'is.solved' : `kind.${row.kind}`)}</dd>
                    </div>
                    <div>
                        <dt>{t('desk.where')}</dt>
                        <dd>
                            {t(`place.${row.place}`)}
                            {many && ` (${row.targets})`}
                            {row.signin && row.place !== 'signin' && `${comma}${t('desk.signin')}`}
                            {row.status && `${comma}${t('desk.status')}`}
                            {row.loud !== 'no' && `${comma}${t(`loud.${row.loud}`)}`}
                        </dd>
                    </div>
                    {(row.start || row.end || (row.state !== 'over' && !row.solved)) && (
                        <div>
                            <dt>{t('desk.when')}</dt>
                            <dd>
                                {row.start && row.end ? <Span start={row.start} end={row.end} /> : row.start ? <>{t('desk.from')} <Time at={row.start} /></> : row.end ? <>{t('desk.until')} <Time at={row.end} /></> : null}
                                {!row.end && !row.solved && `${row.start ? comma : ''}${t(row.auto && row.state !== 'draft' ? 'desk.auto_end' : 'desk.no_end')}`}
                                {row.repeat !== 'none' && `${comma}${t(`repeat.${row.repeat}`)}`}{' '}
                                <Countdown note={{ kind: row.kind, start: row.start, end: row.end, over: row.state === 'over' || row.state === 'draft' }} />
                            </dd>
                        </div>
                    )}
                    {row.letters && (
                        <div>
                            <dt>{t('desk.letters')}</dt>
                            <dd>{t('desk.sent', { sent: row.letters.sent, all: row.letters.all })}{row.letters.failed > 0 && `${comma}${t('desk.failed', { count: row.letters.failed })}`}</dd>
                        </div>
                    )}
                    {row.author && (
                        <div>
                            <dt>{t('desk.author')}</dt>
                            <dd>
                                <bdi>{row.author}</bdi>
                            </dd>
                        </div>
                    )}
                </dl>
            </div>
            <div className='newsx-row-actions'>
                {row.kind === 'trouble' && row.state !== 'over' && (
                    <Button isSecondary size='small' onClick={() => setTelling(true)}>
                        {t('update.add')}
                    </Button>
                )}
                <Button isSecondary size='small' onClick={() => void area.note(row.id)}>
                    {t('edit')}
                </Button>
                {(row.state === 'live' || row.state === 'planned') && (
                    <Button isSecondary size='small' onClick={() => setAsking('end')}>
                        {t('desk.end')}
                    </Button>
                )}
                {(row.state === 'draft' || row.state === 'over') && (
                    <Button isSecondary size='small' onClick={() => setAsking('remove')}>
                        {t('remove')}
                    </Button>
                )}
            </div>
            <Dialog open={asking !== null} onClose={() => !busy && setAsking(null)} title={t(asking === 'remove' ? 'desk.ask_remove' : 'desk.ask_end')}>
                <div ref={mark} dir={dir} className='newsx-root newsx-dialog'>
                    <p>{t(asking === 'remove' ? 'desk.ask_remove_more' : 'desk.ask_end_more')}</p>
                    <div className='newsx-buttons'>
                        <Button isSecondary disabled={busy} onClick={() => setAsking(null)}>
                            {t('cancel')}
                        </Button>
                        <Button color={asking === 'remove' ? 'red' : 'primary'} isLoading={busy} onClick={() => void act()}>
                            {t(asking === 'remove' ? 'remove' : 'desk.end')}
                        </Button>
                    </div>
                </div>
            </Dialog>
            {telling && <UpdateDialog id={row.id} onClose={() => setTelling(false)} />}
        </li>
    );
}
