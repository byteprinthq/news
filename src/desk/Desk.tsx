import { PageContentBlock, PageHeading } from '@pterodactyl/sdk';
import { useWords, whenWorded } from '../words';
import Notes from './Notes';

/** For writers who are no administrators: the notes and nothing else. */
function Desk() {
    const { t, dir } = useWords();

    return (
        <PageContentBlock title={t('desk.title')}>
            <div dir={dir} className='newsx-root newsx-page'>
                <PageHeading title={t('desk.title')} description={t('desk.about')} />
                <Notes />
            </div>
        </PageContentBlock>
    );
}

export default whenWorded(Desk);
