import { Alert, Button, bytesToString, Dialog, Input, toast, useDebouncedCallback } from '@pterodactyl/sdk';
import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query';
import { ExternalLink } from 'lucide-react';
import { useState } from 'react';
import { useApi, type Offered } from '../api';
import { Box, Pending, Shut, Wrong } from '../ui';
import { apart, number, useWords, when } from '../words';
import { Icon } from './Icon';
import { mark } from '../mark';

interface Found {
    plugins: Offered[];
    page: number;
    pages: number;
    total: number;
}

export function Search({ has, folder, onChange, onClose }: { has: Set<string>; folder: string; onChange: () => void; onClose: () => void }) {
    const { t, locale } = useWords();
    const api = useApi();
    const [words, setWords] = useState('');
    const [page, setPage] = useState(1);
    const [needs, setNeeds] = useState<string[]>([]);
    const look = useDebouncedCallback((text: string) => {
        setWords(text.trim());
        setPage(1);
    }, 400);
    const list = useQuery({ queryKey: api.key('search', words, page), queryFn: () => api.get<Found>('/plugins/search', { words, page }), placeholderData: keepPreviousData, staleTime: 600_000, retry: false });
    const install = useMutation({
        mutationFn: (name: string) => api.post<{ name: string; needs: string[]; file: string; size: number; folder: string }>(`/plugins/${name}/install`),
        onSuccess: (done) => {
            toast.success(t('plugins.put', { file: apart(done.file), size: apart(bytesToString(done.size)), folder: apart(done.folder) }));
            setNeeds((before) => [...new Set([...before, ...done.needs])].filter((one) => one !== done.name));
            onChange();
        },
    });
    const missing = needs.filter((name) => !has.has(name));
    const data = list.data;
    return (
        <Box open onClose={onClose} title={t('search.title')} description={t('search.about')}>
            <div ref={mark} className='rustt-form'>
                <Input type='search' autoFocus aria-label={t('search.words')} placeholder={t('search.words')} maxLength={80} onChange={(event) => look(event.target.value)} />
                <p className='rustt-quiet'>{t('search.goes', { folder: apart(folder) })}</p>
                {missing.length > 0 && (
                    <Alert type='warning' title={t('search.needs')}>
                        <div className='rustt-picks'>
                            {missing.map((name) => (
                                <button key={name} type='button' disabled={install.isPending} onClick={() => install.mutate(name)}>
                                    {t('search.install_name', { name: apart(name) })}
                                </button>
                            ))}
                        </div>
                    </Alert>
                )}
                <Wrong error={install.error} />
                {!data ? (
                    <Pending error={list.isFetching ? null : list.error} again={() => void list.refetch()} />
                ) : data.plugins.length === 0 ? (
                    <p className='rustt-none'>{t('nothing_found')}</p>
                ) : (
                    <ul className='rustt-rows rustt-found' aria-busy={list.isPlaceholderData}>
                        {data.plugins.map((one) => (
                            <li key={one.name} className='rustt-row rustt-plugin'>
                                <Icon url={one.icon} />
                                <div className='rustt-row-text'>
                                    <span className='rustt-row-name'>
                                        <bdi>{one.title}</bdi>
                                        <bdi className='rustt-quiet rustt-number'>{one.version}</bdi>
                                        {one.page && (
                                            <a className='rustt-plain' href={one.page} target='_blank' rel='noreferrer' aria-label={t('search.page', { name: one.title })} title={t('search.page', { name: one.title })}>
                                                <ExternalLink aria-hidden />
                                            </a>
                                        )}
                                    </span>
                                    <span className='rustt-quiet'>
                                        <bdi>{one.about}</bdi>
                                    </span>
                                    <span className='rustt-quiet'>
                                        <bdi dir='ltr'>{one.name}.cs</bdi>
                                        <bdi>{t('plugins.by', { name: apart(one.author) })}</bdi>
                                        <bdi>{t('search.downloads', { number: number(one.downloads, locale) })}</bdi>
                                        {one.at && <bdi>{t('search.updated', { when: when(one.at, locale) })}</bdi>}
                                    </span>
                                </div>
                                <div className='rustt-row-acts'>
                                    {has.has(one.name) ? (
                                        <span className='rustt-quiet'>{t('search.has')}</span>
                                    ) : (
                                        <Button size='small' isSecondary aria-label={t('search.install_name', { name: one.title })} disabled={install.isPending} isLoading={install.isPending && install.variables === one.name} onClick={() => install.mutate(one.name)}>
                                            {t('search.install')}
                                        </Button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                {data && data.pages > 1 && (
                    <nav className='rustt-pages' aria-label={t('search.pages')}>
                        <Button size='small' isSecondary color='grey' disabled={page <= 1} onClick={() => setPage(page - 1)}>
                            {t('search.previous')}
                        </Button>
                        <span className='rustt-number'>{t('search.at', { page: number(data.page, locale), pages: number(data.pages, locale) })}</span>
                        <Button size='small' isSecondary color='grey' disabled={page >= data.pages} onClick={() => setPage(page + 1)}>
                            {t('search.next')}
                        </Button>
                    </nav>
                )}
            </div>
            <Dialog.Footer>
                <Shut />
            </Dialog.Footer>
        </Box>
    );
}
