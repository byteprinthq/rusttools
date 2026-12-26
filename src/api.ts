import { http, httpErrorToHuman, useCurrentServerRequired } from '@pterodactyl/sdk';

export type WipeKind = 'map' | 'both' | 'all';

/** When a plan is due. The server counts; the page only shows. */
export interface Rule {
    type: 'weekly' | 'biweekly' | 'monthly' | 'forced';
    zone?: string;
    time?: string;
    weekday?: number;
    nth?: number;
    first?: string;
    after?: number;
}

export interface Seed {
    seed: number;
    size: number | null;
}

export interface MapWish {
    mode: 'keep' | 'new' | 'this' | 'list' | 'own';
    seed?: number;
    size?: number;
    seeds?: Seed[];
    order?: 'turn' | 'chance';
    url?: string;
}

export interface Wants {
    kinds: string[];
    others: string[];
    data: string[];
    map: MapWish;
    minutes: number[];
    text: string;
    backup: boolean;
    /** When there is no room for one more backup. The oldest or a named one is deleted only after the new one is complete. */
    full: 'stop' | 'without' | 'oldest' | 'named';
    free: string | null;
    /** The files that stood in the list. Of anything else only a file whose name says clearly what it is may go. */
    seen: string[];
    start: boolean;
    /** Files by a pattern with * and ?, "data/" in front for the data of plugins. Plans from before 1.1.0 have none. */
    patterns?: string[];
    /** Told the console before the server is saved and stopped. */
    commands?: string[];
}

export interface Plan {
    id: number;
    on: boolean;
    kind: WipeKind;
    rule: Rule;
    wants: Wants;
    note: string | null;
    by: string;
    next: string | null;
}

export interface MapNow {
    seed: string | null;
    size: string | null;
    url: string | null;
}

export interface Wipe {
    id: number;
    kind: WipeKind | 'back' | 'restart';
    status: 'running' | 'done' | 'failed' | 'cancelled' | 'skipped';
    step: string;
    steps: string[];
    note: string | null;
    by: string;
    planned: boolean;
    due: string;
    finished: string | null;
    /** When the step of now is given up, and the word for what comes then. */
    ends: { at: string; then: 'stop' | 'killed' | 'cancel' | 'watch' } | null;
    cancel: boolean;
    cancelling: boolean;
    kept: boolean;
    folder: string | null;
    files: Moved[];
    left: string[];
    backup: string | null;
    freed: string | null;
    without: boolean;
    from: MapNow | null;
    to: MapNow | null;
}

export interface FileThere {
    name: string;
    size: number;
}

/** `new`: it did not stand in the list somebody confirmed. */
export interface Moved extends FileThere {
    new: boolean;
}

export interface Look {
    folder: string;
    kinds: { kind: string; disputed: boolean; part: 'map' | 'blueprints' | 'people'; for: WipeKind[]; files: FileThere[] }[];
    others: FileThere[];
    stays: string[];
    data: { folder: string; files: { name: string; size: number | null; locked: boolean }[] } | null;
    map: MapNow & { fixed: boolean };
    state: string;
    backup: 'free' | 'full' | 'off' | 'right';
    backups: { id: string; name: string; size: number; at: string }[];
    rights: string[];
}

export interface Wipes {
    /** wipes: a day, 0 is any number. */
    limits: { wipes: number; wiped: number; plans: number; free: string | null };
    keeps: { copies: number; days: number };
    plans: Plan[];
    running: Wipe | null;
    history: Wipe[];
}

export interface Plugin {
    name: string;
    file: string;
    size: number;
    changed: string;
    read: boolean;
    title: string | null;
    author: string | null;
    version: string | null;
    about: string | null;
    needs: string[];
    config: boolean;
    old: boolean;
}

export interface Plugins {
    umod: boolean;
    framework: { value: string; fixed: boolean } | null;
    mods: 'oxide' | 'carbon' | null;
    folder?: string;
    plugins: Plugin[];
    removed: string[];
    more: boolean;
}

export interface Loaded {
    file: string | null;
    title: string | null;
    state: 'loaded' | 'unloaded' | 'failed';
    why: string | null;
}

export interface Offered {
    name: string;
    title: string;
    about: string;
    author: string;
    version: string;
    at: string | null;
    downloads: number;
    page: string | null;
    icon?: string | null;
}

export interface Setting {
    key: string;
    group: string;
    kind: 'text' | 'long' | 'link' | 'tags' | 'number' | 'decimal' | 'switch' | 'choice' | 'zone';
    default: string;
    value: string;
    from: 'file' | 'start' | 'game';
    least: number | null;
    most: number | null;
    choices: string[] | null;
    fixed: boolean;
}

export interface Settings {
    file: boolean;
    settings: Setting[];
    path: string;
    tags: string[][];
    state: string;
}

export interface Person {
    id: string;
    name: string;
    reason: string;
}

export interface People {
    owners: Person[];
    moderators: Person[];
    bans: Person[];
    state: string;
}

export interface Player {
    id: string;
    name: string;
    ping: number;
    seconds: number;
    health: number;
}

/** What `serverinfo` of the game said, and when. */
export interface Info {
    at: number;
    people: number;
    most: number;
    queued: number;
    joining: number;
    frames: number;
    things: number;
    memory: number;
    in: number;
    out: number;
    uptime: number;
    map: string;
    time: number | null;
    wiped: number | null;
    version: string | null;
    protocol: string | null;
}

export interface Fault {
    what: string;
    way: 'wipes' | 'updates' | 'plugins' | 'figures' | 'restart' | null;
    about: Record<string, string | number>;
}

export interface State {
    state: string;
    info: Info | null;
    machine: { memory: number; memory_most: number; disk: number; disk_most: number; cpu: number; uptime: number };
    figures: boolean;
    running: Wipe | null;
    next: { at: number; kind: WipeKind } | null;
    wiped: number | null;
    faults: Fault[];
    insights: boolean;
    map: MapNow | null;
}

/** [seconds since 1970, people, frames, things, memory in MB, bytes in, bytes out] */
export type Point = [number, number, number, number, number, number, number];
export interface Figures {
    on: boolean;
    every: number;
    days: number;
    step: number;
    points: Point[];
}

export interface Version {
    is: string | null;
    newest: string | null;
    at: number | null;
    old: boolean;
}

export interface RestartPlan {
    on: boolean;
    what: ('game' | 'framework')[];
    when: 'now' | 'empty' | 'time';
    time: string | null;
    zone: string | null;
    minutes: number[];
    text: string;
    apart: number;
}

export interface Updates {
    state: string;
    mods: 'oxide' | 'carbon' | null;
    versions: Partial<Record<'game' | 'oxide' | 'carbon', Version>>;
    /** Whether the egg brings the newest at every start. Null: it does not say. */
    start: boolean | null;
    restart: RestartPlan | null;
    plugins: { on: boolean; time: string; zone: string } | null;
    by: string | null;
    turn: { at: number; done: string[]; back: string[] } | null;
    bad: Record<string, string>;
    waits: { do: boolean; why: 'none' | 'tried' | 'wipe' | 'people' | 'time' | 'rights' | null; for: string; at: number | null } | null;
    rights: string[];
    history: (Wipe & { for: string })[];
}

export interface Helper {
    there: boolean;
    possible: boolean;
    version: string | null;
    newest: string;
}

export interface Somebody {
    id: string;
    name: string;
    first: number | null;
    last: number | null;
    played: number;
    kills: number | null;
    deaths: number | null;
    online: boolean;
    health: number | null;
    ping: number | null;
    seconds: number | null;
    role: 'owner' | 'moderator' | null;
    banned: boolean;
    reason?: string | null;
}

export interface Everybody {
    state: string;
    page: number;
    pages: number;
    found: number;
    counts: { all: number; online: number };
    at: number | null;
    helper: Helper;
    people: Somebody[];
}

export interface About {
    state: string;
    helper: Helper;
    at: number | null;
    person: Somebody;
    can: { console: boolean; bodies: boolean; address: boolean; helper: boolean };
    history: { what: string; about: string; by: string | null; at: number }[];
}

export interface Body {
    online: boolean;
    sleeping: boolean;
    dead: boolean;
    wounded: boolean;
    health: number;
    health_most: number;
    food: number;
    food_most: number;
    water: number;
    water_most: number;
    bleeding: number;
    radiation: number;
    temperature: number;
    wet: number;
    x: number;
    y: number;
    z: number;
    grid: string;
    ping: number;
    seconds: number;
    violations: number;
    muted: boolean;
    address: string | null;
}

/** [position, uid, shortname, name, amount, condition, most condition, what a blueprint teaches] */
export type Item = [number, string, string, string, number, number | null, number | null, string | null];
export interface Slots {
    size: number;
    items: Item[];
}
export type Part = 'wear' | 'belt' | 'main' | 'pack';

/** What the server says about somebody right now. `game`: without our helper it only knows whether they are here. */
export interface Now {
    by: 'game' | 'helper';
    at: number;
    online: boolean;
    body: Body | null;
    bag: Record<Part, Slots | null> | null;
    counted: { first: number; last: number; played: number; kills: number; deaths: number } | null;
    since?: number;
}

/** What umod.org knows about the plugins that are here. */
export interface Known {
    more: boolean;
    asked: string[];
    plugins: Record<string, { icon: string | null; version: string; author: string; downloads: number; at: string | null; page: string | null; title: string }>;
}

/** All calls of the page go through here, to the routes of routes/server.php. */
export function useApi() {
    const { uuid } = useCurrentServerRequired().attributes;
    const at = `/api/client/servers/${uuid}/extensions/rusttools`;
    const long = { timeout: 60_000 };
    return {
        uuid,
        key: (...rest: (string | number)[]) => ['rusttools', uuid, ...rest],
        get: async <T>(path: string, params?: Record<string, string | number>) => (await http.get<T>(at + path, { ...long, params })).data,
        post: async <T = unknown>(path: string, body: object = {}) => (await http.post<T>(at + path, body, long)).data,
        put: async <T = unknown>(path: string, body: object) => (await http.put<T>(at + path, body, long)).data,
        remove: async <T = unknown>(path: string) => (await http.delete<T>(at + path, long)).data,
    };
}

export type Say = (key: string, values?: Record<string, string | number>) => string;

/** Our own answers carry a word when something cannot be done; the languages have a sentence for each. */
export const stopOf = (error: unknown): string | null => {
    const stop = (error as { response?: { data?: { stop?: unknown } } } | null)?.response?.data?.stop;
    return typeof stop === 'string' ? stop : null;
};

/** The fields the panel refused (422), as Laravel names them: "rule.first", "map.seeds.3.seed". */
export const refusedFields = (error: unknown): string[] => {
    const { status, data } = (error as { response?: { status?: number; data?: { errors?: { meta?: { source_field?: string } }[] } } } | null)?.response ?? {};
    return status === 422 && Array.isArray(data?.errors) ? data.errors.map((one) => one.meta?.source_field ?? '').filter(Boolean) : [];
};

/** A sentence of our own for everything. What the panel says itself is English and names fields nobody sees, so it only stands in where it knows more. */
export function problem(t: Say, error: unknown): string {
    const stop = stopOf(error);
    const response = (error as { response?: { status?: number; data?: { about?: Record<string, string> } } } | null)?.response;
    if (stop) return t(`stops.${stop}`, { name: response?.data?.about?.name ?? '', right: response?.data?.about?.right ?? '', num: response?.data?.about?.num ?? '' });
    const status = response?.status;
    if (!status) return t('stops.away');
    if (status === 409) return httpErrorToHuman(error);
    return t(`stops.${{ 403: 'forbidden', 404: 'gone', 422: 'refused', 429: 'often', 502: 'node', 503: 'node', 504: 'node' }[status] ?? 'trouble'}`);
}
