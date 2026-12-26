import { Alert, Button, bytesToString, Card, Input, Select, toast, useServerPermission } from '@pterodactyl/sdk';
import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ExternalLink } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useApi, type Everybody, type Known, type Loaded, type Plugin, type Plugins as Data } from '../api';
import { HelperCard } from '../HelperCard';
import { Restart } from '../Restart';
import { useDesk } from '../Strip';
import { Dot, Field, Pending, Sure, Wrong } from '../ui';
import { apart, number, useWords } from '../words';
import { All } from './All';
import { Icon } from './Icon';
import { Config } from './Config';
import { Search } from './Search';

const tones = { loaded: 'good', unloaded: 'off', failed: 'bad' } as const;

export function Plugins() {
    const { t, locale, problem } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const may = useServerPermission('ext.rusttools.plugins');
    const console = useServerPermission('control.console');
    const [search, setSearch] = useState('');
    const [adding, setAdding] = useState(false);
    const [all, setAll] = useState(false);
    const desk = useDesk();
    const [config, setConfig] = useState<string | null>(null);
    const [removing, setRemoving] = useState<string | null>(null);
    const list = useQuery({ queryKey: api.key('plugins'), queryFn: () => api.get<Data>('/plugins') });
    const data = list.data;
    const loaded = useQuery({ queryKey: api.key('loaded'), queryFn: () => api.get<{ plugins: Loaded[] }>('/plugins/loaded'), enabled: console && !!data?.mods && data.plugins.length > 0, retry: false, staleTime: 60_000, refetchOnWindowFocus: false });
    // One question for all of them. What umod.org was not asked yet comes with the next one, a few at a time.
    const names = data?.plugins.map((one) => one.name) ?? [];
    const about = useInfiniteQuery({
        queryKey: api.key('about', names.join()),
        queryFn: () => api.post<Known>('/plugins/about', { names }),
        initialPageParam: 0,
        getNextPageParam: (last, pages) => (last.more && pages.length < 60 ? pages.length : undefined),
        enabled: !!data?.umod && !data.more && names.length > 0,
        staleTime: 3_600_000,
        refetchOnWindowFocus: false,
        retry: false,
    });
    const { hasNextPage, isFetchingNextPage, fetchNextPage, isError } = about;
    useEffect(() => {
        if (!hasNextPage || isFetchingNextPage || isError) return;
        const later = setTimeout(() => void fetchNextPage(), 700);
        return () => clearTimeout(later);
    }, [hasNextPage, isFetchingNextPage, isError, fetchNextPage]);
    const known = about.data?.pages.at(-1)?.plugins ?? {};
    const check = useMutation({
        mutationFn: () => api.post<Known>('/plugins/about', { names, again: true }),
        onSuccess: (first) => queries.setQueryData(api.key('about', names.join()), { pages: [first], pageParams: [0] }),
        onError: (error) => toast.error(problem(error)),
    });
    // The server reads a few files per question. The rest comes with the next one.
    const more = data?.more;
    const { refetch } = list;
    useEffect(() => {
        if (more && !list.isFetching && !list.error) void refetch();
    }, [more, list.isFetching, list.error, refetch]);

    const again = (later = 0) => {
        void queries.invalidateQueries({ queryKey: api.key('plugins') });
        if (later) setTimeout(() => void queries.invalidateQueries({ queryKey: api.key('loaded') }), later);
    };
    const act = useMutation({
        mutationFn: ({ name, what }: { name: string; what: 'install' | 'back' | 'load' | 'unload' | 'reload' }) => (what === 'install' || what === 'back' ? api.post(`/plugins/${name}/${what}`) : api.post(`/plugins/${name}/tell`, { do: what })),
        onSuccess: (_, { name, what }) => {
            toast.success(t(`plugins.${what === 'install' ? 'update' : what}_done`, { name: apart(name) }));
            again(2500);
        },
        onError: (error) => toast.error(problem(error)),
    });
    const remove = useMutation({
        mutationFn: (name: string) => api.remove(`/plugins/${name}`),
        onSuccess: (_, name) => {
            toast.success(t('plugins.remove_done', { name: apart(name) }), { action: { label: t('undo'), onClick: () => act.mutate({ name, what: 'back' }) } });
            setRemoving(null);
            again(2500);
        },
    });
    if (!data) return <Pending error={list.error} again={() => void refetch()} />;
    if (!data.mods) return <NoMods data={data} may={may} />;

    const state = (one: Plugin) => loaded.data?.plugins.find((it) => (it.file ? it.file === one.name : it.title === one.title));
    const words = search.trim().toLowerCase();
    const found = data.plugins.filter((one) => `${one.name} ${one.title} ${one.author} ${one.about}`.toLowerCase().includes(words));
    const fresh = (one: Plugin) => {
        const it = known[one.name];
        return it?.version && one.version && newer(it.version, one.version) ? it.version : null;
    };
    const updates = data.plugins.filter(fresh);
    const done = about.isSuccess && !hasNextPage;
    const same = (one: Plugin) => sameAuthor(one.author, known[one.name]?.author);
    const safe = updates.filter(same);

    return (
        <div className='rustt-stack'>
            <div className='rustt-bar'>
                <Input type='search' aria-label={t('look_for')} placeholder={t('look_for')} value={search} onChange={(event) => setSearch(event.target.value)} />
                {data.umod && data.plugins.length > 0 && (
                    <Button isSecondary color='grey' isLoading={check.isPending || about.isFetching} onClick={() => check.mutate()}>
                        {t('plugins.check')}
                    </Button>
                )}
                {may && data.umod && <Button onClick={() => setAdding(true)}>{t('plugins.add')}</Button>}
            </div>
            {done && (
                <div className='rustt-bar'>
                    <p className='rustt-quiet' aria-live='polite'>
                        {t('plugins.updates', { count: updates.length })} {t('plugins.updates_about')}
                    </p>
                    {may && safe.length > 1 && (
                        <Button isSecondary onClick={() => setAll(true)}>
                            {t('plugins.all')}
                        </Button>
                    )}
                </div>
            )}
            <Card
                className='rustt-plugins'
                title={t('plugins.title', { count: data.plugins.length, name: data.mods === 'oxide' ? 'Oxide' : 'Carbon' })}
                actions={
                    console && data.plugins.length > 0 ? (
                        <Button size='small' isSecondary color='grey' isLoading={loaded.isFetching} onClick={() => void loaded.refetch()}>
                            {t('refresh')}
                        </Button>
                    ) : undefined
                }
            >
                {loaded.error && !loaded.isFetching && <p className='rustt-quiet'>{problem(loaded.error)}</p>}
                {data.folder && data.plugins.length > 0 && <p className='rustt-quiet'>{t('plugins.folder', { folder: apart(data.folder) })}</p>}
                {found.length === 0 ? (
                    <p className='rustt-none'>{t(data.plugins.length ? 'nothing_found' : 'plugins.none')}</p>
                ) : (
                    <ul className='rustt-rows'>
                        {found.map((one) => {
                            const is = state(one);
                            const newer = fresh(one);
                            const it = known[one.name];
                            const busy = act.isPending && act.variables.name === one.name;
                            const missing = one.needs.filter((name) => !data.plugins.some((other) => other.name === name));
                            return (
                                <li key={one.name} className='rustt-row rustt-plugin'>
                                    <Icon url={it?.icon} />
                                    <div className='rustt-row-text'>
                                        <span className='rustt-row-name'>
                                            {(is || missing.length > 0) && <Dot tone={missing.length ? 'bad' : tones[is!.state]} />}
                                            <bdi>{one.title ?? one.name}</bdi>
                                            {one.version && <bdi className='rustt-quiet rustt-number'>{one.version}</bdi>}
                                            {is && !missing.length && <span className='rustt-quiet'>{t(`plugins.${is.state}`)}</span>}
                                        </span>
                                        {missing.length > 0 && (
                                            <span className='rustt-wrong'>
                                                {t('plugins.needs', { names: apart(missing.join(', ')) })} {is && <span className='rustt-quiet'>({t(`plugins.${is.state}`)})</span>}
                                            </span>
                                        )}
                                        <span className='rustt-quiet'>
                                            {one.author && <bdi>{t('plugins.by', { name: apart(one.author) })}</bdi>}
                                            {one.about && <bdi>{one.about}</bdi>}
                                        </span>
                                        <span className='rustt-quiet'>
                                            <bdi dir='ltr'>{one.file}</bdi>
                                            <bdi className='rustt-number'>{bytesToString(one.size)}</bdi>
                                            {it && <bdi className='rustt-number'>{t('search.downloads', { number: number(it.downloads, locale) })}</bdi>}
                                            {it?.page && (
                                                <a className='rustt-link' href={it.page} target='_blank' rel='noreferrer' aria-label={t('search.page', { name: one.title ?? one.name })}>
                                                    umod.org
                                                </a>
                                            )}
                                        </span>
                                        {is?.why && (
                                            <bdi dir='ltr' className='rustt-wrong'>
                                                {is.why}
                                            </bdi>
                                        )}
                                        {newer && <span className='rustt-new'>{t('plugins.newer', { version: apart(newer) })}</span>}
                                        {newer && it && !same(one) && (
                                            <span className='rustt-quiet'>{t('plugins.other_author', { name: apart(it.author) })}</span>
                                        )}
                                    </div>
                                    {may && (
                                        <div className='rustt-row-acts'>
                                            {newer && (
                                                <Button size='small' isLoading={busy && act.variables.what === 'install'} onClick={() => act.mutate({ name: one.name, what: 'install' })}>
                                                    {t('plugins.update')}
                                                </Button>
                                            )}
                                            {one.config && (
                                                <Button.Text className='rustt-text' size='small' onClick={() => setConfig(one.name)}>
                                                    {t('plugins.config')}
                                                </Button.Text>
                                            )}
                                            {is && console && (
                                                <Button.Text className='rustt-text' size='small' disabled={busy} onClick={() => act.mutate({ name: one.name, what: is.state === 'loaded' ? 'unload' : 'load' })}>
                                                    {t(is.state === 'loaded' ? 'plugins.unload' : 'plugins.load')}
                                                </Button.Text>
                                            )}
                                            {is?.state === 'loaded' && console && (
                                                <Button.Text className='rustt-text' size='small' disabled={busy} onClick={() => act.mutate({ name: one.name, what: 'reload' })}>
                                                    {t('plugins.reload')}
                                                </Button.Text>
                                            )}
                                            {one.old && (
                                                <Button.Text className='rustt-text' size='small' disabled={busy} onClick={() => act.mutate({ name: one.name, what: 'back' })}>
                                                    {t('plugins.back')}
                                                </Button.Text>
                                            )}
                                            <Button.Text className='rustt-text' size='small' onClick={() => setRemoving(one.name)}>
                                                {t('plugins.remove')}
                                            </Button.Text>
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}
            </Card>
            {data.removed.length > 0 && may && (
                <Card className='rustt-removed' title={t('plugins.removed')}>
                    <p className='rustt-quiet'>{t('plugins.removed_about')}</p>
                    <ul className='rustt-rows rustt-long'>
                        {data.removed.map((name) => (
                            <li key={name} className='rustt-row'>
                                <span className='rustt-row-name'>
                                    <bdi>{name}</bdi>
                                </span>
                                <Button.Text className='rustt-text' size='small' disabled={act.isPending} onClick={() => act.mutate({ name, what: 'back' })}>
                                    {t('plugins.bring')}
                                </Button.Text>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
            {desk.data && <Ours state={desk.data.state} />}
            {data.framework && <Framework data={data} may={may} />}
            {all && <All plugins={safe.map((one) => ({ name: one.name, title: one.title ?? one.name, is: one.version!, newest: fresh(one)!, icon: known[one.name]?.icon ?? null }))} onDone={() => again(4000)} onClose={() => setAll(false)} />}
            {adding && <Search folder={data.folder ?? ''} has={new Set(data.plugins.map((one) => one.name))} onChange={() => again(2500)} onClose={() => setAdding(false)} />}
            {config && <Config name={config} onSaved={() => setTimeout(() => again(1), 1500)} onClose={() => setConfig(null)} />}
            <Sure open={removing !== null} onClose={() => setRemoving(null)} title={t('plugins.remove_title', { name: apart(removing ?? '') })} go={t('plugins.remove')} pending={remove.isPending} error={remove.error} onGo={() => remove.mutate(removing!)}>
                {t('plugins.remove_ask')}
            </Sure>
        </div>
    );
}

/** Versions of plugins are numbers with dots; anything else counts as new when it is another one. */
export function newer(a: string, b: string): boolean {
    const [x, y] = [a, b].map((one) => one.split('.').map(Number));
    if (x!.some(Number.isNaN) || y!.some(Number.isNaN)) return a !== b;
    for (let n = 0; n < Math.max(x!.length, y!.length); n++) if ((x![n] ?? 0) !== (y![n] ?? 0)) return (x![n] ?? 0) > (y![n] ?? 0);
    return false;
}

const sameAuthor = (a: string | null, b: string | undefined) => !!a && !!b && (a.toLowerCase().includes(b.toLowerCase()) || b.toLowerCase().includes(a.toLowerCase()));

/** The helper has its card here too: it is a plugin, but not one of the list. */
function Ours({ state }: { state: string }) {
    const api = useApi();
    const people = useServerPermission('ext.rusttools.people');
    const reads = useServerPermission('file.read-content');
    const known = useQuery({ queryKey: api.key('known', 'online', '', 1), queryFn: () => api.get<Everybody>('/known', { show: 'online', page: 1 }), enabled: people && reads });
    return known.data ? <HelperCard helper={known.data.helper} state={state} /> : null;
}

function NoMods({ data, may }: { data: Data; may: boolean }) {
    const { t } = useWords();
    return (
        <div className='rustt-stack'>
            <Alert type='info' title={t('mods.none')}>
                {t(data.framework && !data.framework.fixed ? 'mods.none_choose' : 'mods.none_ask')}
            </Alert>
            {data.framework && <Framework data={data} may={may} />}
        </div>
    );
}

/** The egg installs what this says at the next start. */
function Framework({ data, may }: { data: Data; may: boolean }) {
    const { t } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const now = data.framework!.value;
    const [value, setValue] = useState(now);
    const [asking, setAsking] = useState(false);
    const restarts = useServerPermission('ext.rusttools.updates');
    const desk = useDesk();
    const save = useMutation({
        mutationFn: () => api.put<{ checks: boolean }>('/framework', { value }),
        onSuccess: ({ checks }) => {
            // It comes with the next start, so that is offered at once.
            if (restarts && desk.data?.state === 'running') setAsking(true);
            toast.success(t(checks ? 'mods.saved_checks' : 'mods.saved'));
            void queries.invalidateQueries({ queryKey: api.key('plugins') });
        },
    });
    const off = !may || data.framework!.fixed;
    return (
        <Card className='rustt-framework' title={t('mods.title')}>
            <div className='rustt-inline'>
                <Field label={t('mods.which')} help={t(off ? 'mods.fixed' : 'mods.about')}>
                    {(id) => <Select id={id} disabled={off} value={value} onChange={(next) => setValue(String(next))} options={[...new Set(['oxide', 'carbon', 'vanilla', now])].map((one) => ({ value: one, label: ['oxide', 'carbon', 'vanilla'].includes(one) ? t(`mods.${one}`) : one }))} />}
                </Field>
                {value !== now && (
                    <Button isLoading={save.isPending} onClick={() => save.mutate()}>
                        {t(value === 'vanilla' ? 'save' : 'mods.install')}
                    </Button>
                )}
            </div>
            <Wrong error={save.error} />
            {asking && <Restart why={t('mods.restart')} onClose={() => setAsking(false)} />}
            <p className='rustt-links'>
                <a href='https://docs.oxidemod.com' target='_blank' rel='noreferrer'>
                    Oxide <ExternalLink aria-hidden />
                </a>
                <a href='https://carbonmod.gg' target='_blank' rel='noreferrer'>
                    Carbon <ExternalLink aria-hidden />
                </a>
            </p>
        </Card>
    );
}
