import { useEffect, useState } from 'react';
import { PageContentBlock, PageHeading, useNavigationBlocker } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { settingsQuery } from '../api';
import { Pending, Tabs } from '../parts';
import { useWords, whenWorded } from '../words';
import Notes from './Notes';
import SettingsForm from './Settings';
import StatusForm from './Status';
import { useAddress, sure } from '../step';

const tabs = ['notes', 'status', 'settings'] as const;

function Admin() {
    const { t, dir } = useWords();
    const [asked, go] = useAddress('tab');
    const tab = tabs.find((one) => one === asked) ?? 'notes';
    const [dirty, setDirty] = useState(false);
    const { data, error, refetch } = useQuery(settingsQuery);
    useNavigationBlocker(dirty, { confirm: sure(t('leave')) });

    useEffect(() => setDirty(false), [tab]);

    return (
        <PageContentBlock title={t('title')}>
            <div dir={dir} className='newsx-root newsx-page'>
                <PageHeading title={t('title')} description={t('desk.about')} />
                <Tabs id='newsx-tab' label={t('title')} tabs={tabs.map((value) => ({ value, label: t(`tab.${value}`) }))} value={tab} onChange={go} />
                <div role='tabpanel' id='newsx-tab-panel' aria-labelledby={`newsx-tab-${tab}`} key={tab} className='newsx-in'>
                    {tab === 'notes' ? (
                        <Notes />
                    ) : !data ? (
                        <Pending error={error} again={() => void refetch()} />
                    ) : tab === 'status' ? (
                        <StatusForm settings={data} dirty={dirty} onDirty={setDirty} />
                    ) : (
                        <SettingsForm settings={data} dirty={dirty} onDirty={setDirty} />
                    )}
                </div>
            </div>
        </PageContentBlock>
    );
}

export default whenWorded(Admin);
