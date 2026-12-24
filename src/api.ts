import { http, httpErrorToHuman } from '@pterodactyl/sdk';
import { keepPreviousData, queryOptions, useQuery } from '@tanstack/react-query';
import type { Language } from './words';

export type Kind = 'info' | 'work' | 'trouble' | 'good';
export type Place = 'everywhere' | 'list' | 'nodes' | 'eggs' | 'servers' | 'signin' | 'admins';
export type Step = 'looking' | 'found' | 'watching' | 'solved';
export type State = 'draft' | 'planned' | 'live' | 'over';

/** A note the way people get it: in one language. */
export interface Card {
    id: number;
    kind: Kind;
    title: string;
    text: string;
    language: string;
    link: string | null;
    link_text: string;
    closable: boolean;
    pinned: boolean;
    start: string | null;
    end: string | null;
    repeat: Repeat;
    running: boolean;
    over: boolean;
    solved: boolean;
    at: string;
    updates: { id: number; state: Step; at: string; text: string; language: string }[];
}

export interface Shown extends Card {
    place: Place;
    unread: boolean;
    closed: boolean;
    servers?: string[];
}

export type Repeat = 'none' | 'daily' | 'weekly' | 'monthly';
export type Texts = Partial<Record<Language, { title: string; text: string; link_text?: string }>>;

export interface Draft {
    published: boolean;
    kind: Kind;
    place: Place;
    targets: number[];
    texts: Texts;
    main: Language;
    link: string | null;
    signin: boolean;
    status: boolean;
    closable: boolean;
    pinned: boolean;
    starts_at: string | null;
    ends_at: string | null;
    ahead: number;
    repeat: Repeat;
    repeat_until: string | null;
    zone: string;
    mail: boolean;
}

export interface Note extends Draft {
    id: number;
    state: State;
    mailed: boolean;
    auto: boolean;
    solved: boolean;
    updates: { id: number; state: Step; at: string; texts: Partial<Record<Language, string>> }[];
}

export interface Row {
    id: number;
    state: State;
    kind: Kind;
    title: string;
    language: string;
    place: Place;
    targets: number;
    signin: boolean;
    status: boolean;
    pinned: boolean;
    auto: boolean;
    repeat: Repeat;
    solved: boolean;
    /** Written by the panel and touched by nobody. */
    unused: boolean;
    start: string | null;
    end: string | null;
    from: string | null;
    updates: number;
    at: string | null;
    author: string | null;
    letters: { sent: number; all: number; failed: number } | null;
}

export interface Options {
    line: 'top' | 'bottom';
    page: boolean;
    intro: Partial<Record<Language, string>>;
    auto: 'off' | 'draft' | 'publish';
    after: number;
    pace: number;
}

export interface NodeRow {
    id: number;
    node: string;
    name: string;
    shown: boolean;
    answers: boolean | null;
}

export interface Settings {
    options: Options;
    address: string;
    nodes: NodeRow[];
}

export const base = '/api/client/extensions/news';
export const adminBase = '/api/admin/extensions/news';
const get = async <T,>(url: string, params?: object): Promise<T> => (await http.get<T>(url, { params })).data;

export const nowQuery = (language: string, server?: string) =>
    queryOptions({
        queryKey: ['newsx', 'now', language, server ?? ''],
        queryFn: () => get<{ notes: Shown[]; unread: number; line: Options['line']; writer: boolean }>(`${base}/now`, { language, server }),
        staleTime: 60_000,
        refetchInterval: 120_000,
        placeholderData: keepPreviousData,
        retry: 1,
    });
export const allQuery = (language: string, page: number) =>
    queryOptions({
        queryKey: ['newsx', 'all', language, page],
        queryFn: () => get<{ notes: Shown[]; more: boolean; mail: boolean; page: string | null }>(`${base}/all`, { language, page }),
        placeholderData: keepPreviousData,
    });
export const deskQuery = (view: 'open' | 'over', page: number, language: string) =>
    queryOptions({
        queryKey: ['newsx', 'desk', view, page, language],
        queryFn: () => get<{ notes: Row[]; total: number; page: number; per_page: number }>(`${base}/desk`, { view, page, language }),
        placeholderData: keepPreviousData,
        refetchInterval: 60_000,
    });
export const noteQuery = (id: string) => queryOptions({ queryKey: ['newsx', 'note', id], queryFn: () => get<Note>(`${base}/desk/${id}`), refetchOnWindowFocus: false, staleTime: 0, gcTime: 0 });
export const settingsQuery = queryOptions({ queryKey: ['newsx', 'settings'], queryFn: () => get<Settings>(`${adminBase}/options`), refetchOnWindowFocus: false });
export const writersQuery = queryOptions({ queryKey: ['newsx', 'writers'], queryFn: async () => (await get<{ writers: Writer[] }>(`${adminBase}/writers`)).writers });
export interface Writer {
    id: number;
    username: string;
    email: string;
}
export const targetsQuery = (kind: string, search: string, ids?: number[]) =>
    queryOptions({
        queryKey: ['newsx', 'targets', kind, search, ids?.join() ?? null],
        queryFn: () => get<{ targets: { id: number; name: string }[]; short: boolean }>(`${base}/desk/targets/${kind}`, ids ? { ids } : { search: search || undefined }),
        placeholderData: keepPreviousData,
        enabled: !ids || ids.length > 0,
    });
export const peopleQuery = (place: Place, targets: number[]) =>
    queryOptions({ queryKey: ['newsx', 'people', place, targets.join()], queryFn: async () => (await get<{ people: number }>(`${base}/desk/people`, { place, targets })).people });
export const signinQuery = (language: string) =>
    queryOptions({ queryKey: ['newsx', 'signin', language], queryFn: () => get<{ notes: Card[]; page: string | null }>('/status/sign-in.json', { lang: language }), staleTime: 60_000, retry: 1 });

/** For the screens only writers may open. Administrators have them in the admin area. */
export function useWriter() {
    return useQuery({ ...nowQuery('en'), queryKey: ['newsx', 'writer'], staleTime: 300_000, refetchInterval: false }).data?.writer ?? false;
}

/** What does not fit, by field, in our own words; '' holds what belongs to no field. */
export function problems(cause: unknown, t: (key: string) => string): Record<string, string> {
    const errors = (cause as { response?: { data?: { errors?: { detail?: string; meta?: { source_field?: string; rule?: string } }[] } } })?.response?.data?.errors ?? [];
    const found: Record<string, string> = {};
    for (const { detail, meta } of errors) {
        if (!meta?.source_field) continue;
        const why = ['required', 'after', 'address', 'missing', 'admin'].find((one) => detail === one || meta.rule?.startsWith(one)) ?? 'unfit';
        found[meta.source_field] ??= t(`wrong.${why}`);
    }

    return Object.keys(found).length ? found : { '': httpErrorToHuman(cause) };
}
