import { Button, Card, Input, useServerPermission } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useRef, useState } from 'react';
import { useApi, type Everybody as Data, type Somebody } from './api';
import { HelperCard } from './HelperCard';
import { Dot, Pending, Wrong } from './ui';
import { lasted, number, useWords, when } from './words';

const shows = ['all', 'online', 'team', 'banned'] as const;

/** Everybody who was ever seen here, fifty at a time. The list itself comes from the panel; only looking who plays asks the game. */
export function Everybody({ open }: { open: (id: string) => void }) {
    const { t, locale } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const console = useServerPermission('control.console');
    const [typed, setTyped] = useState('');
    const [q, setQ] = useState('');
    const [show, setShow] = useState<(typeof shows)[number]>('all');
    const [page, setPage] = useState(1);
    useEffect(() => {
        const later = setTimeout(() => {
            setQ(typed.trim());
            setPage(1);
        }, 250);
        return () => clearTimeout(later);
    }, [typed]);
    const list = useQuery({ queryKey: api.key('known', show, q, page), queryFn: () => api.get<Data>('/known', { show, page, ...(q ? { q } : {}) }), placeholderData: (old) => old });
    const look = useMutation({ mutationFn: () => api.post('/known'), onSettled: () => queries.invalidateQueries({ queryKey: api.key('known') }) });
    const data = list.data;
    const on = data?.state === 'running';
    // Once by itself, when nobody looked for a minute.
    const once = useRef(false);
    const need = on && console && Date.now() / 1000 - (data?.at ?? 0) > 60;
    const { mutate } = look;
    useEffect(() => {
        if (!need || once.current) return;
        once.current = true;
        mutate();
    }, [need, mutate]);
    if (!data) return <Pending error={list.error} again={() => void list.refetch()} />;
    return (
        <>
            <Card
                title={t('people.everybody')}
                actions={
                    on && console ? (
                        <Button size='small' isSecondary color='grey' isLoading={look.isPending} onClick={() => look.mutate()}>
                            {t('refresh')}
                        </Button>
                    ) : undefined
                }
            >
                <div className='rustt-stack'>
                    <div className='rustt-bar'>
                        <Input type='search' aria-label={t('people.search')} placeholder={t('people.search')} value={typed} maxLength={64} onChange={(event) => setTyped(event.target.value)} />
                        <div className='rustt-picks' role='group' aria-label={t('people.show')}>
                            {shows.map((one) => (
                                <button
                                    key={one}
                                    type='button'
                                    aria-pressed={show === one}
                                    onClick={() => {
                                        setShow(one);
                                        setPage(1);
                                    }}
                                >
                                    {t(`people.show_${one}`)}
                                    {(one === 'all' || one === 'online') && <span className='rustt-quiet rustt-number'>{number(data.counts[one], locale)}</span>}
                                </button>
                            ))}
                        </div>
                    </div>
                    <p className='rustt-quiet'>{!on ? t('people.off_known') : data.at ? t('people.looked', { when: when(new Date(data.at * 1000).toISOString(), locale) }) : t('people.not_looked')}</p>
                    <Wrong error={look.error} />
                    {data.people.length === 0 ? (
                        <p className='rustt-none'>{t(q ? 'nothing_found' : show === 'online' ? 'people.nobody' : 'people.known_none')}</p>
                    ) : (
                        <ul className='rustt-rows rustt-found' aria-busy={list.isPlaceholderData}>
                            {data.people.map((one) => (
                                <PersonRow key={one.id} one={one} open={open} />
                            ))}
                        </ul>
                    )}
                    {data.pages > 1 && (
                        <div className='rustt-pages'>
                            <Button.Text className='rustt-text' size='small' disabled={data.page <= 1} onClick={() => setPage(data.page - 1)}>
                                {t('people.before')}
                            </Button.Text>
                            <span className='rustt-number'>{t('people.page', { page: number(data.page, locale), pages: number(data.pages, locale) })}</span>
                            <Button.Text className='rustt-text' size='small' disabled={data.page >= data.pages} onClick={() => setPage(data.page + 1)}>
                                {t('people.next')}
                            </Button.Text>
                        </div>
                    )}
                </div>
            </Card>
            <HelperCard helper={data.helper} state={data.state} />
        </>
    );
}

function PersonRow({ one, open }: { one: Somebody; open: (id: string) => void }) {
    const { t, locale } = useWords();
    return (
        <li>
            <a
                className='rustt-person'
                href={`#part=people&who=${one.id}`}
                onClick={(event) => {
                    if (event.ctrlKey || event.metaKey || event.shiftKey) return;
                    event.preventDefault();
                    open(one.id);
                }}
            >
                <span className='rustt-row-text'>
                    <span className='rustt-row-name'>
                        <Dot tone={one.online ? 'good' : 'off'} />
                        <bdi>{one.name || one.id}</bdi>
                        {one.role && <span className='rustt-quiet'>{t(`people.${one.role}`)}</span>}
                        {one.banned && <span className='rustt-wrong'>{t('people.is_banned')}</span>}
                    </span>
                    <span className='rustt-quiet rustt-number'>
                        <bdi>{one.id}</bdi>
                    </span>
                </span>
                <span className='rustt-person-facts rustt-quiet rustt-number'>
                    {one.online ? (
                        <>
                            {one.health !== null && <span>{t('people.has_health', { num: number(Math.round(one.health), locale) })}</span>}
                            {one.ping !== null && <span>{t('people.ping', { ping: number(one.ping, locale) })}</span>}
                            {one.seconds !== null && <span>{t('people.here_for', { time: lasted(one.seconds, locale) })}</span>}
                        </>
                    ) : (
                        one.last !== null && <span>{t('people.last_seen', { when: when(new Date(one.last * 1000).toISOString(), locale) })}</span>
                    )}
                </span>
            </a>
        </li>
    );
}
