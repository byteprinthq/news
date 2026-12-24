import { usePanelLocation, usePanelNavigate } from '@pterodactyl/sdk';

/** The same pages stand in the admin area and, for writers who are no administrators, in the account. */
export function useArea() {
    const admin = !usePanelLocation().pathname.startsWith('/account');
    const go = usePanelNavigate();

    return {
        admin,
        list: () => go({ extension: 'news', screen: admin ? 'admin' : 'desk' }),
        note: (id: number | 'new', kind?: string) => go({ extension: 'news', screen: admin ? 'admin-note' : 'desk-note', params: { note: String(id) }, search: kind ? { kind } : undefined }),
    };
}
