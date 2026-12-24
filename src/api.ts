import { http, httpErrorToHuman, useCurrentServerRequired } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';

export type Say = (key: string, values?: Record<string, string | number>) => string;

export interface Job {
    id: number;
    kind: string;
    status: 'waiting' | 'running' | 'done' | 'failed' | 'cancelled';
    step: 'warn' | 'save' | 'stop' | 'act' | 'start';
    note: string | null;
    cancellable: boolean;
    due: string | null;
    at: string;
    about: { name?: string; hours?: number; files?: number; bytes?: number; whole?: boolean };
    kept: boolean;
    moving: { done: number; all: number } | null;
}

export interface Restart {
    minutes: number[];
    message: string;
}

export interface Overview {
    edition: 'se' | 'sa';
    state: string;
    uptime: number | null;
    map: { name: string; title: string | null; known: boolean };
    mods: number;
    slots: string;
    cluster: string | null;
    warnings: { code: string; name?: string }[];
    job: Job | null;
    event: Job | null;
    history: Job[];
}

export interface MapData {
    edition: 'se' | 'sa';
    current: string;
    maps: Record<string, string>;
    worlds: string[];
    may: boolean;
    has: boolean;
    mods: boolean;
    state: string;
}

export interface Mod {
    id: string;
    name: string;
}

export interface Mods {
    edition: 'se' | 'sa';
    has: boolean;
    mods: Mod[];
    ini: string[] | null;
    may: boolean;
    limit: number;
    state: string;
}

export interface Rate {
    name: string;
    now: string | null;
    start: string | null;
    key: string;
}

export interface Rates {
    rates: Rate[];
    presets: Record<string, Record<string, string>>;
    event: Job | null;
    events: boolean;
    may: boolean;
    state: string;
}

export interface Entry {
    id: string;
    name: string;
}

export interface People {
    edition: 'se' | 'sa';
    admins: Entry[] | null;
    whitelist: Entry[];
    whitelist_on: boolean;
    whitelist_may: boolean;
    too_big: boolean;
    bans: (Entry & { at: string })[];
    state: string;
}

export interface Online {
    players: Entry[] | null;
    said: string[];
    at: string;
}

export interface Sort {
    kind: SaveFile['kind'];
    count: number;
    size: number;
    files: SaveFile[];
}
export interface SaveFile {
    path: string;
    folder: string;
    name: string;
    size: number;
    changed: string;
    kind: 'world' | 'copy' | 'character' | 'tribe' | 'other';
    map: string | null;
}

export interface Saves {
    files: Sort[];
    worlds: SaveFile[];
    maps: string[];
    map: string;
    wipes: Job[];
    state: string;
    cluster: string | null;
    may: boolean;
    copies: number;
    days: number;
}

export interface Member {
    uuid: string | null;
    name: string | null;
    self: boolean;
    checks: string[];
    checked: boolean;
    map: string | null;
    job: Job | null;
}

export interface ClusterData {
    cluster: { id: string; folder: string | null; rules: Record<string, boolean>; members: Member[] } | null;
    others: { uuid: string; name: string }[];
    folders: string[];
    may: boolean;
    limit: number;
    args: boolean;
    state: string;
}

export function useApi() {
    const { uuid } = useCurrentServerRequired().attributes;
    const base = `/api/client/servers/${uuid}/extensions/arktools`;

    return {
        uuid,
        key: (...more: string[]) => ['arktools', uuid, ...more],
        get: async <T>(path: string) => (await http.get<T>(base + path)).data,
        post: async <T>(path: string, data?: unknown) => (await http.post<T>(base + path, data)).data,
        put: async <T>(path: string, data?: unknown) => (await http.put<T>(base + path, data)).data,
        del: async <T>(path: string) => (await http.delete<T>(base + path)).data,
    };
}

export function useRead<T>(path: string, part: string, every?: (data: T | undefined) => number | false) {
    const api = useApi();
    return useQuery({
        queryKey: api.key(part, path),
        queryFn: () => api.get<T>(path),
        refetchInterval: every ? (query) => every(query.state.data) : false,
        staleTime: 10_000,
        retry: false,
    });
}

/** Everything of this server is read again, after something changed. */
export function useAgain() {
    const api = useApi();
    const client = useQueryClient();
    return () => client.invalidateQueries({ queryKey: api.key() });
}

export const stopOf = (error: unknown): string | null => (error as { response?: { data?: { stop?: string } } } | null)?.response?.data?.stop ?? null;

export function problem(t: Say, error: unknown): string {
    const response = (error as { response?: { status?: number; data?: { about?: Record<string, string | number> } } } | null)?.response;
    const stop = stopOf(error);
    if (stop) return t(`stops.${stop}`, { name: response?.data?.about?.name ?? '', count: Number(response?.data?.about?.count ?? 0), right: response?.data?.about?.right ?? '' });
    const status = response?.status;
    if (!status) return t('stops.away');
    if (status === 409) return httpErrorToHuman(error);
    return t(`stops.${{ 403: 'forbidden', 404: 'gone', 422: 'refused', 429: 'often', 502: 'node', 503: 'node', 504: 'node' }[status] ?? 'trouble'}`);
}
