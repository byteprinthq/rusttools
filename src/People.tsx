import { Button, Card, Dialog, Input, Select, toast, useServerPermission } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useAddress } from './address';
import { useApi, type People as Lists, type Person } from './api';
import { Everybody } from './Everybody';
import { mark } from './mark';
import { One } from './One';
import { Box, Field, isPerson, Pending, Shut, toWrong, Wrong } from './ui';
import { apart, useWords } from './words';

export type Act = 'kick' | 'ban' | 'unban' | 'owner' | 'moderator' | 'nothing';
const times = ['60m', '1d', '3d', '7d', '1M'];

export function People() {
    const [who, open] = useAddress('who');
    return isPerson(who) ? <One key={who} id={who} back={() => open('')} /> : <All open={open} />;
}

function All({ open }: { open: (id: string) => void }) {
    const { t } = useWords();
    const api = useApi();
    const console = useServerPermission('control.console');
    const [asking, setAsking] = useState<{ act: Act; person: { id: string; name: string } | null } | null>(null);
    const lists = useQuery({ queryKey: api.key('people'), queryFn: () => api.get<Lists>('/people') });
    if (!lists.data) return <Pending error={lists.error} again={() => void lists.refetch()} />;
    const { owners, moderators, bans, state } = lists.data;
    const on = state === 'running';
    const team = [...owners.map((one) => ({ ...one, role: 'owner' })), ...moderators.map((one) => ({ ...one, role: 'moderator' }))];

    return (
        <div className='rustt-stack'>
            <Everybody open={open} />
            <Card
                className='rustt-team'
                title={t('people.team')}
                actions={
                    <Button size='small' isSecondary onClick={() => setAsking({ act: 'moderator', person: null })}>
                        {t('people.add')}
                    </Button>
                }
            >
                <p className='rustt-quiet'>{t('people.team_about')}</p>
                {team.length === 0 ? (
                    <p className='rustt-none'>{t('people.team_none')}</p>
                ) : (
                    <ul className='rustt-rows'>
                        {team.map((one) => (
                            <Row key={one.id + one.role} person={one} note={t(`people.${one.role}`)}>
                                <Button.Text className='rustt-text' size='small' onClick={() => setAsking({ act: 'nothing', person: one })}>
                                    {t('people.nothing')}
                                </Button.Text>
                            </Row>
                        ))}
                    </ul>
                )}
            </Card>
            <Card
                className='rustt-bans'
                title={t('people.bans')}
                actions={
                    on && console ? (
                        <Button size='small' isSecondary onClick={() => setAsking({ act: 'ban', person: null })}>
                            {t('people.ban')}
                        </Button>
                    ) : undefined
                }
            >
                {!on && <p className='rustt-quiet'>{t('people.bans_off')}</p>}
                {bans.length === 0 ? <p className='rustt-none'>{t('people.bans_none')}</p> : <Bans bans={bans} ask={(person) => setAsking({ act: 'unban', person })} />}
            </Card>
            {asking && <Ask key={asking.act + asking.person?.id} {...asking} onClose={() => setAsking(null)} />}
        </div>
    );
}

function Bans({ bans, ask }: { bans: Person[]; ask: (person: Person) => void }) {
    const { t } = useWords();
    const [search, setSearch] = useState('');
    const words = search.trim().toLowerCase();
    const found = words ? bans.filter((one) => `${one.id} ${one.name} ${one.reason}`.toLowerCase().includes(words)) : bans;
    return (
        <>
            {bans.length > 8 && <Input type='search' aria-label={t('look_for')} placeholder={t('look_for')} value={search} onChange={(event) => setSearch(event.target.value)} />}
            <ul className='rustt-rows rustt-long'>
                {found.slice(0, 200).map((one) => (
                    <Row key={one.id} person={one} note={one.reason}>
                        <Button.Text className='rustt-text' size='small' onClick={() => ask(one)}>
                            {t('people.unban')}
                        </Button.Text>
                    </Row>
                ))}
            </ul>
            {found.length === 0 && <p className='rustt-none'>{t('nothing_found')}</p>}
            {found.length > 200 && <p className='rustt-quiet'>{t('people.bans_more', { count: found.length - 200 })}</p>}
        </>
    );
}

const Row = ({ person, note, children }: { person: { id: string; name: string }; note: string; children: React.ReactNode }) => (
    <li className='rustt-row'>
        <div className='rustt-row-text'>
            <span className='rustt-row-name'>
                <bdi>{person.name || person.id}</bdi>
            </span>
            <span className='rustt-quiet'>
                <bdi className='rustt-number'>{person.id}</bdi>
                {note && <bdi>{note}</bdi>}
            </span>
        </div>
        <div className='rustt-row-acts'>{children}</div>
    </li>
);

export function Ask({ act, person, onClose }: { act: Act; person: { id: string; name: string } | null; onClose: () => void }) {
    const { t } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const [id, setId] = useState(person?.id ?? '');
    const [name, setName] = useState(person?.name ?? '');
    const [reason, setReason] = useState('');
    const [time, setTime] = useState('');
    const [role, setRole] = useState<'moderator' | 'owner'>('moderator');
    const gives = act === 'moderator';
    const [tried, setTried] = useState(false);
    const good = isPerson(id);
    const send = useMutation({
        mutationFn: () => api.post('/people', { do: gives ? role : act, id: id.trim(), name, reason, time: act === 'ban' && time ? time : null }),
        onSuccess: () => {
            toast.success(t(`people.${act}_done`, { name: apart(name || id) }));
            onClose();
            // The server writes its file a moment after the command.
            setTimeout(() => void queries.invalidateQueries({ queryKey: api.key('people') }), 1500);
            for (const one of ['known', 'person']) void queries.invalidateQueries({ queryKey: api.key(one) });
        },
    });
    return (
        <Box open onClose={onClose} title={person ? t(`people.${act}_title`, { name: apart(person.name || person.id) }) : t(act === 'ban' ? 'people.ban' : 'people.add')} description={t(`people.${act}_about`)} dirty={reason.trim() !== '' || (!person && (id + name).trim() !== '')} busy={send.isPending}>
            <form
                id='rustt-ask'
                ref={mark}
                className='rustt-form'
                onSubmit={(event) => {
                    event.preventDefault();
                    setTried(true);
                    if (good) send.mutate();
                    else toWrong();
                }}
            >
                {!person && (
                    <>
                        <Field label={t('people.id')} help={t('people.id_help')} wrong={(tried || id.trim().length >= 17) && !good ? t('people.id_wrong') : null}>
                            {(field, about) => <Input id={field} aria-describedby={about} dir='ltr' inputMode='numeric' autoFocus value={id} maxLength={20} onChange={(event) => setId(event.target.value)} />}
                        </Field>
                        <Field label={t('people.name')} help={t('people.name_help')}>
                            {(field, about) => <Input id={field} aria-describedby={about} value={name} maxLength={64} onChange={(event) => setName(event.target.value)} />}
                        </Field>
                    </>
                )}
                {gives && (
                    <Field label={t('people.role')} help={t(`people.${role}_help`)}>
                        {(field) => <Select id={field} value={role} onChange={(value) => setRole(value as typeof role)} options={(['moderator', 'owner'] as const).map((one) => ({ value: one, label: t(`people.${one}`) }))} />}
                    </Field>
                )}
                {(act === 'kick' || act === 'ban') && (
                    <Field label={t('people.reason')} help={t('people.reason_help')}>
                        {(field, about) => <Input id={field} aria-describedby={about} value={reason} maxLength={200} onChange={(event) => setReason(event.target.value)} />}
                    </Field>
                )}
                {act === 'ban' && (
                    <Field label={t('people.time')}>{(field) => <Select id={field} value={time} onChange={(value) => setTime(String(value))} options={['', ...times].map((one) => ({ value: one, label: t(`people.time_${one || 'ever'}`) }))} />}</Field>
                )}
                <Wrong error={send.error} />
            </form>
            <Dialog.Footer>
                <Shut busy={send.isPending} />
                <Button type='submit' form='rustt-ask' color={act === 'kick' || act === 'ban' ? 'red' : 'primary'} isLoading={send.isPending}>
                    {t(gives ? 'people.give' : `people.${act}`)}
                </Button>
            </Dialog.Footer>
        </Box>
    );
}
