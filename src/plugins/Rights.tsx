import { Alert, Button, Card, Dialog, Input, Select, toast } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { stopOf, useApi } from '../api';
import { mark } from '../mark';
import { Box, Field, isPerson, Pending, Shut, Sure, toWrong, Wrong } from '../ui';
import { apart, useWords } from '../words';

interface Groups {
    mods: 'oxide' | 'carbon';
    groups: string[];
    permissions: string[];
}
interface Group {
    people: string[];
    rights: string[];
    parent: string | null;
}
interface Change {
    do: 'grant' | 'revoke' | 'add' | 'remove' | 'join' | 'leave';
    group: string;
    sure?: boolean;
    permission?: string;
    person?: string;
}

/** Groups first, then what a group may do and who is in it. The server is asked by command, because it keeps these lists itself. */
export function Rights() {
    const { t } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const [chosen, setChosen] = useState<string | null>(null);
    const [adding, setAdding] = useState(false);
    const [name, setName] = useState('');
    const [tried, setTried] = useState(false);
    const [asks, setAsks] = useState<{ what: Change; why: string } | null>(null);
    const list = useQuery({ queryKey: api.key('rights'), queryFn: () => api.get<Groups>('/rights'), retry: false, staleTime: 60_000, refetchOnWindowFocus: false });
    const change = useMutation({
        mutationFn: (what: Change) => api.post<{ said: string }>('/rights', what),
        onSuccess: ({ said }, what) => {
            // The sentence of the server: it knows whether it worked.
            toast.info(t('rights.said', { text: apart(said) }));
            if (what.do === 'remove') {
                // Gone at once; asking the server for the new list takes a few seconds.
                queries.setQueryData<Groups>(api.key('rights'), (old) => old && { ...old, groups: old.groups.filter((one) => one !== what.group) });
                queries.removeQueries({ queryKey: api.key('group', what.group) });
            } else void queries.invalidateQueries({ queryKey: api.key('group', what.group) });
            if (what.do === 'add' || what.do === 'remove') void queries.invalidateQueries({ queryKey: api.key('rights') });
            if (what.do === 'add') setChosen(what.group);
            if (what.do === 'remove') setChosen(null);
            setAdding(false);
            setAsks(null);
            setName('');
            setTried(false);
        },
        // The server says when a change makes somebody as strong as the owner. Then it waits for a clear yes.
        onError: (error, what) => {
            const why = stopOf(error);
            if (why?.startsWith('sure_')) setAsks({ what, why });
        },
    });
    if (list.error && !list.isFetching && ['offline', 'no_mods'].includes(stopOf(list.error) ?? ''))
        return (
            <div className='rustt-stack'>
                <Alert type='info'>{t(stopOf(list.error) === 'offline' ? 'rights.off' : 'stops.no_mods')}</Alert>
                <div>
                    <Button isSecondary color='grey' onClick={() => void list.refetch()}>
                        {t('again')}
                    </Button>
                </div>
            </div>
        );
    if (!list.data) return <Pending error={list.isFetching ? null : list.error} again={() => void list.refetch()} />;
    const { groups, permissions } = list.data;
    const good = /^[A-Za-z0-9_-]{1,60}$/.test(name);
    const group = chosen && groups.includes(chosen) ? chosen : groups[0];

    return (
        <div className='rustt-stack'>
            <Card className='rustt-explain' title={t('rights.how')}>
                <ol className='rustt-how'>
                    <li>{t('rights.how_1')}</li>
                    <li>{t('rights.how_2')}</li>
                    <li>{t('rights.how_3')}</li>
                </ol>
            </Card>
            <Card
                className='rustt-groups'
                title={t('rights.groups')}
                actions={
                    <Button size='small' isSecondary onClick={() => setAdding(true)}>
                        {t('rights.add')}
                    </Button>
                }
            >
                <div role='group' aria-label={t('rights.groups')} className='rustt-picks'>
                    {groups.map((one) => (
                        <button key={one} type='button' aria-pressed={one === group} onClick={() => setChosen(one)}>
                            <bdi>{one}</bdi>
                        </button>
                    ))}
                </div>
                {groups.length === 0 && <p className='rustt-none'>{t('rights.none')}</p>}
                {group && <One key={group} name={group} permissions={permissions} change={change.mutate} busy={change.isPending} />}
                {!adding && !asks && !stopOf(change.error)?.startsWith('sure_') && <Wrong error={change.error} />}
            </Card>
            <Sure open={asks !== null} onClose={() => setAsks(null)} title={t('rights.sure')} go={t('rights.sure_go')} pending={change.isPending} error={asks && !stopOf(change.error)?.startsWith('sure_') ? change.error : null} onGo={() => asks && change.mutate({ ...asks.what, sure: true })}>
                {asks && t(`stops.${asks.why}`, { name: apart(asks.what.group) })}
            </Sure>
            <Box
                open={adding}
                dirty={name !== ''}
                busy={change.isPending}
                onClose={() => {
                    setAdding(false);
                    setName('');
                    setTried(false);
                }}
                title={t('rights.add')}
            >
                <form
                    id='rustt-ask'
                    ref={mark}
                    className='rustt-form'
                    onSubmit={(event) => {
                        event.preventDefault();
                        setTried(true);
                        if (good) change.mutate({ do: 'add', group: name });
                        else toWrong();
                    }}
                >
                    <Field label={t('rights.name')} help={t('rights.name_help')} wrong={(tried || name) && !good ? t('rights.name_wrong') : null}>
                        {(id, about) => <Input id={id} aria-describedby={about} dir='ltr' autoFocus maxLength={60} value={name} onChange={(event) => setName(event.target.value)} />}
                    </Field>
                    <Wrong error={change.error} />
                </form>
                <Dialog.Footer>
                    <Shut busy={change.isPending} />
                    <Button type='submit' form='rustt-ask' isLoading={change.isPending}>
                        {t('rights.add')}
                    </Button>
                </Dialog.Footer>
            </Box>
        </div>
    );
}

function One({ name, permissions, change, busy }: { name: string; permissions: string[]; change: (what: Change) => void; busy: boolean }) {
    const { t } = useWords();
    const api = useApi();
    const [right, setRight] = useState('');
    const [person, setPerson] = useState('');
    const [removing, setRemoving] = useState(false);
    const [tried, setTried] = useState<'' | 'right' | 'person'>('');
    const group = useQuery({ queryKey: api.key('group', name), queryFn: () => api.get<Group>(`/rights/${name}`), retry: false, staleTime: 60_000, refetchOnWindowFocus: false });
    if (!group.data) return <Pending error={group.isFetching ? null : group.error} again={() => void group.refetch()} />;
    const { people, rights, parent } = group.data;
    const built = ['default', 'admin', 'moderator'].includes(name);
    const good = isPerson(person);
    // The star of the framework: all of one plugin, or all of every plugin.
    const makers = [...new Set(permissions.map((one) => one.split('.')[0]!))].filter((one) => permissions.some((it) => it.startsWith(`${one}.`)));
    const offered = [
        ...permissions.map((one) => ({ value: one, label: one })),
        ...makers.map((one) => ({ value: `${one}.*`, label: t('rights.star_of', { name: apart(one), right: apart(`${one}.*`) }) })),
        { value: '*', label: t('rights.star') },
    ].filter((one) => !rights.includes(one.value));
    return (
        <div className='rustt-group-in'>
            {name === 'default' && <p className='rustt-quiet'>{t('rights.default')}</p>}
            {name === 'admin' && <p className='rustt-quiet'>{t('rights.admin')}</p>}
            {parent && <p className='rustt-quiet'>{t('rights.parent', { name: apart(parent) })}</p>}
            <h4>{t('rights.may')}</h4>
            {rights.length === 0 ? (
                <p className='rustt-none'>{t('rights.may_none')}</p>
            ) : (
                <ul className='rustt-rows rustt-long'>
                    {rights.map((one) => (
                        <li key={one} className='rustt-row'>
                            <span className='rustt-row-name'>
                                    <bdi>{one}</bdi>
                                </span>
                            <Button.Text className='rustt-text' size='small' disabled={busy} onClick={() => change({ do: 'revoke', group: name, permission: one })}>
                                {t('rights.revoke')}
                            </Button.Text>
                        </li>
                    ))}
                </ul>
            )}
            {permissions.length === 0 ? (
                <p className='rustt-none'>{t('rights.no_permissions')}</p>
            ) : (
                <div className='rustt-inline'>
                    <Field label={t('rights.permission')} wrong={tried === 'right' && !right ? t('rights.choose_wrong') : null}>
                        {(id, about) => <Select id={id} aria-describedby={about} value={right || null} placeholder={t('rights.choose')} onChange={(value) => setRight(String(value))} options={offered} />}
                    </Field>
                    <Button
                        isSecondary
                        disabled={busy}
                        onClick={() => {
                            setTried(right ? '' : 'right');
                            if (!right) return void toWrong();
                            change({ do: 'grant', group: name, permission: right });
                            setRight('');
                        }}
                    >
                        {t('rights.grant')}
                    </Button>
                </div>
            )}
            <h4>{t('rights.in')}</h4>
            {name === 'default' ? (
                <p className='rustt-none'>{t('rights.everybody')}</p>
            ) : (
                <>
                    {people.length === 0 ? (
                        <p className='rustt-none'>{t('rights.in_none')}</p>
                    ) : (
                        <ul className='rustt-rows rustt-long'>
                            {people.map((one) => {
                                const id = /7656119\d{10}/.exec(one)?.[0];
                                return (
                                    <li key={one} className='rustt-row'>
                                        <span className='rustt-row-name'>
                                    <bdi>{one}</bdi>
                                </span>
                                        {id && (
                                            <Button.Text className='rustt-text' size='small' disabled={busy} onClick={() => change({ do: 'leave', group: name, person: id })}>
                                                {t('rights.leave')}
                                            </Button.Text>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                    <div className='rustt-inline'>
                        <Field label={t('people.id')} wrong={(tried === 'person' || person.trim().length >= 17) && !good ? t('people.id_wrong') : null}>
                            {(id, about) => <Input id={id} aria-describedby={about} dir='ltr' inputMode='numeric' maxLength={20} value={person} onChange={(event) => setPerson(event.target.value)} />}
                        </Field>
                        <Button
                            isSecondary
                            disabled={busy}
                            onClick={() => {
                                setTried(good ? '' : 'person');
                                if (!good) return void toWrong();
                                change({ do: 'join', group: name, person: person.trim() });
                                setPerson('');
                            }}
                        >
                            {t('rights.join')}
                        </Button>
                    </div>
                </>
            )}
            {!built && (
                <div>
                    <Button.Text className='rustt-text' size='small' onClick={() => setRemoving(true)}>
                        {t('rights.remove')}
                    </Button.Text>
                </div>
            )}
            <Sure
                open={removing}
                onClose={() => setRemoving(false)}
                title={t('rights.remove')}
                go={t('delete')}
                onGo={() => {
                    setRemoving(false);
                    change({ do: 'remove', group: name });
                }}
            >
                {t('rights.remove_ask', { name: apart(name) })}
            </Sure>
        </div>
    );
}
