import { Alert, Button, Card, CopyOnClick, Dialog, Input, NumberInput, Select, toast } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useApi, type About, type Body, type Everybody, type Now } from './api';
import { Bag, Give } from './Bag';
import { HelperCard } from './HelperCard';
import { mark } from './mark';
import { Ask, type Act } from './People';
import { nearest, Square, usePlaces } from './Square';
import { Box, Choice, Dot, Fact, Field, Pending, Shut, Sure, toWrong, Wrong } from './ui';
import { apart, exactly, lasted, number, useWords, when } from './words';

export type Wish = { do: string; text?: string; amount?: number; to?: string; x?: number; z?: number; item?: string; uid?: string; part?: string };
const useDoing = (id: string, name: string) => {
    const { t } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    return useMutation({
        mutationFn: (what: Wish) => api.post<{ by: 'game' | 'helper'; body?: Body; given?: number; wanted?: number }>(`/known/${id}`, { ...what, name }),
        onSuccess: (said, what) => {
            // Without the helper nobody says whether it came to pass.
            if (what.do === 'give' && said.given !== undefined && said.given < (said.wanted ?? 0)) toast.warning(t('person.give_part', { num: said.given, most: said.wanted ?? 0 }));
            else toast.success(t(said.by === 'game' ? 'person.told' : `person.${what.do}_done`, { name: apart(name || id) }));
            if (said.body) queries.setQueryData(api.key('card', id), (old: Now | undefined) => old && { ...old, body: said.body!, at: Math.floor(Date.now() / 1000) });
            if (['give', 'take', 'empty', 'kill', 'hurt'].includes(what.do)) void queries.invalidateQueries({ queryKey: api.key('card', id) });
            void queries.invalidateQueries({ queryKey: api.key('person', id) });
        },
    });
};
export type Doing = ReturnType<typeof useDoing>;

/** The page of one person. What is written down comes at once, what the game says a moment later. */
export function One({ id, back }: { id: string; back: () => void }) {
    const { t, locale, problem } = useWords();
    const api = useApi();
    const about = useQuery({ queryKey: api.key('person', id), queryFn: () => api.get<About>(`/known/${id}`) });
    const data = about.data;
    const on = data?.state === 'running';
    const now = useQuery({ queryKey: api.key('card', id), queryFn: () => api.get<Now>(`/known/${id}/now`), enabled: !!data && on && data.can.console, retry: false, staleTime: 20_000, refetchOnWindowFocus: false });
    const name = data?.person.name ?? '';
    const doing = useDoing(id, name);
    const [asking, setAsking] = useState<Act | null>(null);
    const [wants, setWants] = useState<{ what: 'message' | 'to' | 'hurt' | 'kill' | 'give'; place?: { x: number; z: number } } | null>(null);
    const helped = now.data?.by === 'helper';
    const body = now.data?.body ?? null;
    const map = usePlaces(!!body && helped);
    const heading = useRef<HTMLHeadingElement>(null);
    const ready = !!data;
    useEffect(() => {
        if (ready) heading.current?.focus({ preventScroll: true });
    }, [ready]);
    const leave = (
        <Button.Text className='rustt-text rustt-back' size='small' onClick={back}>
            <ArrowLeft aria-hidden />
            {t('person.back')}
        </Button.Text>
    );
    if (!data) return <div className='rustt-stack'><div>{leave}</div><Pending error={about.error} again={() => void about.refetch()} /></div>;
    const { person, can, helper } = data;
    const online = now.data ? now.data.online : person.online;
    const counted = now.data?.counted ?? null;
    const acts = can.bodies && on;
    const alive = acts && !!body && !body.dead;
    const near = body ? nearest(map.data, body) : null;
    const press = (what: string) => doing.mutate({ do: what }, { onError: (error) => toast.error(problem(error)) });
    const why = !on ? 'person.why_off' : !can.console ? 'person.why_console' : !can.bodies ? 'person.why_right' : !helper.there ? 'person.why_helper' : helped && !body ? 'person.why_gone' : null;
    const played = counted?.played ?? person.played;
    const kills = counted?.kills ?? person.kills;
    const deaths = counted?.deaths ?? person.deaths;
    return (
        <div className='rustt-stack'>
            <div>{leave}</div>
            <Card>
                <div className='rustt-head'>
                    <div className='rustt-head-text'>
                        <h2 ref={heading} tabIndex={-1} className='rustt-head-name'>
                            <bdi>{person.name || person.id}</bdi>
                        </h2>
                        <p className='rustt-row-name'>
                            <Dot tone={online ? 'good' : 'off'} />
                            <span className='rustt-quiet'>
                                {online ? t(body?.sleeping ? 'person.sleeping' : 'person.online') : body ? t('person.body_sleeps') : person.last ? t('people.last_seen', { when: when(new Date(person.last * 1000).toISOString(), locale) }) : t('person.never')}
                            </span>
                            {person.role && <span className='rustt-quiet'>{t(`people.${person.role}`)}</span>}
                            {person.banned && <span className='rustt-wrong'>{t('people.is_banned')}</span>}
                        </p>
                        <CopyOnClick text={person.id}>
                            <button type='button' className='rustt-id' title={t('person.copy')}>
                                <bdi dir='ltr'>{person.id}</bdi>
                            </button>
                        </CopyOnClick>
                    </div>
                    <div className='rustt-row-acts'>
                        {on && helper.there && can.console && (
                            <Button isSecondary disabled={!online} onClick={() => setWants({ what: 'message' })}>
                                {t('person.message')}
                            </Button>
                        )}
                        {acts && !helped && online && (
                            <Button isSecondary onClick={() => setWants({ what: 'give' })}>
                                {t('bag.give')}
                            </Button>
                        )}
                        {alive && (
                            <Button isSecondary onClick={() => setWants({ what: 'to' })}>
                                {t('person.to')}
                            </Button>
                        )}
                        {on && can.console && online && (
                            <Button.Danger isSecondary onClick={() => setAsking('kick')}>
                                {t('people.kick')}
                            </Button.Danger>
                        )}
                        {person.banned ? (
                            <Button isSecondary disabled={!on || !can.console} onClick={() => setAsking('unban')}>
                                {t('people.unban')}
                            </Button>
                        ) : (
                            on && can.console && (
                                <Button.Danger isSecondary onClick={() => setAsking('ban')}>
                                    {t('people.ban')}
                                </Button.Danger>
                            )
                        )}
                    </div>
                </div>
                {person.banned && person.reason && <p className='rustt-quiet'>{t('person.ban_why', { why: apart(person.reason) })}</p>}
            </Card>
            {why && <Alert type='info'>{t(why)}</Alert>}
            {now.error ? <Pending error={now.isFetching ? null : now.error} again={() => void now.refetch()} /> : null}
            <div className='rustt-two rustt-one'>
                <div className='rustt-stack'>
                    {now.isLoading && can.console && on && helper.there && <Card title={t('person.condition')}><Pending error={null} again={() => {}} /></Card>}
                    {body && (
                        <Card
                            title={t('person.condition')}
                            actions={
                                <Button size='small' isSecondary color='grey' isLoading={now.isFetching} onClick={() => void now.refetch()}>
                                    {t('refresh')}
                                </Button>
                            }
                        >
                            {body.dead && <p className='rustt-wrong'>{t('person.dead')}</p>}
                            {body.wounded && <p className='rustt-wrong'>{t('person.wounded')}</p>}
                            <Gauge label={t('person.health')} value={body.health} most={body.health_most} tone='health'>
                                {alive && <Button size='small' isSecondary disabled={doing.isPending} onClick={() => press('heal')}>{t('person.heal')}</Button>}
                                {alive && <Button.Danger size='small' isSecondary disabled={doing.isPending} onClick={() => setWants({ what: 'hurt' })}>{t('person.hurt')}</Button.Danger>}
                                {alive && <Button.Danger size='small' isSecondary disabled={doing.isPending} onClick={() => setWants({ what: 'kill' })}>{t('person.kill')}</Button.Danger>}
                            </Gauge>
                            <Gauge label={t('person.food')} value={body.food} most={body.food_most} tone='food'>
                                {alive && <Button size='small' isSecondary disabled={doing.isPending} onClick={() => press('feed')}>{t('person.feed')}</Button>}
                            </Gauge>
                            <Gauge label={t('person.water')} value={body.water} most={body.water_most} tone='water'>
                                {alive && <Button size='small' isSecondary disabled={doing.isPending} onClick={() => press('water')}>{t('person.drink')}</Button>}
                            </Gauge>
                            <dl className='rustt-facts'>
                                <Fact name={t('person.temperature')}>{new Intl.NumberFormat(locale, { style: 'unit', unit: 'celsius', maximumFractionDigits: 0 }).format(body.temperature)}</Fact>
                                {body.wet > 0 && <Fact name={t('person.wet')}>{t('strip.percent', { num: number(Math.round(body.wet), locale) })}</Fact>}
                                {body.bleeding > 0 && <Fact name={t('person.bleeding')}>{number(body.bleeding, locale)}</Fact>}
                                {body.radiation > 0 && <Fact name={t('person.radiation')}>{number(body.radiation, locale)}</Fact>}
                            </dl>
                        </Card>
                    )}
                    {now.data?.bag && <Bag bag={now.data.bag} doing={doing} may={alive} />}
                    <Record history={data.history} />
                </div>
                <div className='rustt-stack'>
                    {body && (
                        <Card title={t('person.where')}>
                            <p>
                                {t('person.grid', { grid: apart(body.grid) })}{' '}
                                {near && <span className='rustt-quiet'>{near.far < 60 ? t('person.at_place', { name: apart(near.name) }) : t('person.near_place', { name: apart(near.name), num: number(near.far, locale) })}</span>}
                            </p>
                            {map.data && <Square map={map.data} body={body} name={name} onPlace={alive ? (x, z) => setWants({ what: 'to', place: { x, z } }) : undefined} />}
                            <p className='rustt-quiet rustt-number'>
                                <bdi dir='ltr'>
                                    {body.x} {body.y} {body.z}
                                </bdi>
                            </p>
                            {alive && map.data && <p className='rustt-quiet'>{t('person.press_map')}</p>}
                        </Card>
                    )}
                    <Card title={t('person.counted')}>
                        <dl className='rustt-facts'>
                            <Fact name={t('person.played')}>{lasted(played, locale)}</Fact>
                            {kills !== null && <Fact name={t('person.kills')}>{number(kills, locale)}</Fact>}
                            {deaths !== null && <Fact name={t('person.deaths')}>{number(deaths, locale)}</Fact>}
                            {body && <Fact name={t('person.violations')}>{number(body.violations, locale)}<span className='rustt-quiet rustt-line'>{t('person.violations_about')}</span></Fact>}
                            {online && (body?.ping ?? person.ping) !== null && <Fact name={t('person.ping')}>{number((body?.ping ?? person.ping)!, locale)} ms</Fact>}
                            {online && (body?.seconds ?? person.seconds) !== null && <Fact name={t('person.here')}>{lasted((body?.seconds ?? person.seconds)!, locale)}</Fact>}
                            {person.first !== null && <Fact name={t('person.first')}>{exactly(new Date(person.first * 1000).toISOString(), locale)}</Fact>}
                            {body?.address && <Fact name={t('person.address')}><bdi dir='ltr'>{body.address}</bdi></Fact>}
                        </dl>
                        <p className='rustt-quiet'>{helped && now.data?.since ? t('person.since', { when: exactly(new Date(now.data.since * 1000).toISOString(), locale) }) : t('person.since_seen')}</p>
                    </Card>
                    <Card title={t('person.standing')}>
                        <div className='rustt-stack'>
                            <div className='rustt-bar'>
                                <p>
                                    {t('people.role')}
                                    <span className='rustt-quiet rustt-line'>{person.role ? t(`people.${person.role}_help`) : t('person.no_role')}</span>
                                </p>
                                <Button.Text className='rustt-text' size='small' onClick={() => setAsking(person.role ? 'nothing' : 'moderator')}>
                                    {t(person.role ? 'people.nothing' : 'person.give_role')}
                                </Button.Text>
                            </div>
                            {on && can.console && (
                                <div className='rustt-bar'>
                                    <p>
                                        {t('person.chat')}
                                        <span className='rustt-quiet rustt-line'>{t(body ? (body.muted ? 'person.is_muted' : 'person.not_muted') : 'person.mute_about')}</span>
                                    </p>
                                    <div className='rustt-row-acts'>
                                        {(!body || !body.muted) && <Button.Text className='rustt-text' size='small' disabled={doing.isPending} onClick={() => press('mute')}>{t('person.mute')}</Button.Text>}
                                        {(!body || body.muted) && <Button.Text className='rustt-text' size='small' disabled={doing.isPending} onClick={() => press('unmute')}>{t('person.unmute')}</Button.Text>}
                                    </div>
                                </div>
                            )}
                        </div>
                    </Card>
                    {(!helper.there || helper.version !== helper.newest) && <HelperCard helper={helper} state={data.state} />}
                </div>
            </div>
            {asking && <Ask key={asking} act={asking} person={{ id, name }} onClose={() => setAsking(null)} />}
            {wants?.what === 'message' && <Message name={name} doing={doing} onClose={() => setWants(null)} />}
            {wants?.what === 'give' && <Give doing={doing} onClose={() => setWants(null)} />}
            {wants?.what === 'to' && <To id={id} name={name} start={wants.place} doing={doing} onClose={() => setWants(null)} />}
            {wants?.what === 'hurt' && <Hurt name={name} doing={doing} onClose={() => setWants(null)} />}
            <Sure
                open={wants?.what === 'kill'}
                title={t('person.kill_title', { name: apart(name || id) })}
                go={t('person.kill')}
                pending={doing.isPending}
                error={doing.error}
                onClose={() => {
                    doing.reset();
                    setWants(null);
                }}
                onGo={() => doing.mutate({ do: 'kill' }, { onSuccess: () => setWants(null) })}
            >
                {t('person.kill_ask')}
            </Sure>
        </div>
    );
}

function Gauge({ label, value, most, tone, children }: { label: string; value: number; most: number; tone: string; children: React.ReactNode }) {
    const { t, locale } = useWords();
    return (
        <div className='rustt-gauge'>
            <div>
                <p>
                    <span className='rustt-label'>{label}</span> <span className='rustt-number'>{t('strip.of', { num: number(Math.round(value), locale), most: number(Math.round(most), locale) })}</span>
                </p>
                <span className='rustt-meter' data-tone={tone} aria-hidden>
                    <span style={{ transform: `scaleX(${most > 0 ? Math.min(1, Math.max(0, value / most)) : 0})` }} />
                </span>
            </div>
            <div className='rustt-row-acts'>{children}</div>
        </div>
    );
}

/** What was done to this person from the panel, and by whom. */
function Record({ history }: { history: About['history'] }) {
    const { t, locale } = useWords();
    return (
        <Card title={t('person.record')}>
            {history.length === 0 ? (
                <p className='rustt-none'>{t('person.record_none')}</p>
            ) : (
                <ul className='rustt-rows rustt-long'>
                    {history.map((one, n) => (
                        <li key={n} className='rustt-row'>
                            <span className='rustt-row-text'>
                                <span>
                                    {t(`record.${one.what}`)} {one.about && <bdi className='rustt-quiet'>{one.about}</bdi>}
                                </span>
                                <span className='rustt-quiet'>{t('history.by', { when: exactly(new Date(one.at * 1000).toISOString(), locale), name: apart(one.by ?? '?') })}</span>
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}

interface Small {
    name: string;
    doing: Doing;
    onClose: () => void;
}

function Message({ name, doing, onClose }: Small) {
    const { t } = useWords();
    const [text, setText] = useState('');
    const [tried, setTried] = useState(false);
    const close = () => {
        doing.reset();
        onClose();
    };
    return (
        <Box open onClose={close} title={t('person.message_title', { name: apart(name) })} dirty={text.trim() !== ''} busy={doing.isPending}>
            <form
                ref={mark}
                className='rustt-form'
                id='rustt-small'
                onSubmit={(event) => {
                    event.preventDefault();
                    setTried(true);
                    if (text.trim()) doing.mutate({ do: 'message', text }, { onSuccess: close });
                    else toWrong();
                }}
            >
                <Field label={t('quick.text')} help={t('person.message_help')} wrong={tried && !text.trim() ? t('stops.empty') : null}>
                    {(id, about) => <Input id={id} aria-describedby={about} autoFocus maxLength={200} value={text} onChange={(event) => setText(event.target.value)} />}
                </Field>
                <Wrong error={doing.error} />
            </form>
            <Dialog.Footer>
                <Shut busy={doing.isPending} />
                <Button type='submit' form='rustt-small' isLoading={doing.isPending}>{t('quick.send')}</Button>
            </Dialog.Footer>
        </Box>
    );
}

function Hurt({ name, doing, onClose }: Small) {
    const { t } = useWords();
    const [amount, setAmount] = useState(10);
    const close = () => {
        doing.reset();
        onClose();
    };
    return (
        <Box open onClose={close} title={t('person.hurt_title', { name: apart(name) })} busy={doing.isPending}>
            <form
                ref={mark}
                className='rustt-form'
                id='rustt-small'
                onSubmit={(event) => {
                    event.preventDefault();
                    doing.mutate({ do: 'hurt', amount }, { onSuccess: close });
                }}
            >
                <Field label={t('person.hurt_amount')} help={t('person.hurt_help')}>
                    {(id, about) => <NumberInput id={id} aria-describedby={about} min={1} max={1000} value={amount} onValueChange={(value: number | null) => setAmount(Math.min(1000, Math.max(1, Number(value) || 1)))} />}
                </Field>
                <Wrong error={doing.error} />
            </form>
            <Dialog.Footer>
                <Shut busy={doing.isPending} />
                <Button type='submit' form='rustt-small' color='red' isLoading={doing.isPending}>{t('person.hurt')}</Button>
            </Dialog.Footer>
        </Box>
    );
}

/** To another person, to a place of the map by its name, or to numbers. */
function To({ id, name, start, doing, onClose }: Small & { id: string; start?: { x: number; z: number } }) {
    const { t } = useWords();
    const api = useApi();
    const [kind, setKind] = useState<'person' | 'place' | 'numbers'>(start ? 'numbers' : 'person');
    const people = useQuery({ queryKey: api.key('known', 'online', '', 1), queryFn: () => api.get<Everybody>('/known', { show: 'online', page: 1 }) });
    const map = usePlaces(true);
    const others = (people.data?.people ?? []).filter((one) => one.id !== id);
    const places = [...(map.data?.places ?? [])].sort((a, b) => a[0].localeCompare(b[0]));
    const [who, setWho] = useState('');
    const [place, setPlace] = useState('');
    const [x, setX] = useState(String(start?.x ?? 0));
    const [z, setZ] = useState(String(start?.z ?? 0));
    const [tried, setTried] = useState(false);
    const whole = (text: string) => /^-?\d{1,4}(\.\d+)?$/.test(text.trim());
    const spot = places[Number(place)];
    const wish: Wish | null = kind === 'person' ? (who ? { do: 'to', to: who } : null) : kind === 'place' ? (place !== '' && spot ? { do: 'place', x: spot[1], z: spot[2] } : null) : whole(x) && whole(z) ? { do: 'place', x: Number(x), z: Number(z) } : null;
    const close = () => {
        doing.reset();
        onClose();
    };
    return (
        <Box open onClose={close} title={t('person.to_title', { name: apart(name) })} busy={doing.isPending}>
            <form
                ref={mark}
                className='rustt-form'
                id='rustt-small'
                onSubmit={(event) => {
                    event.preventDefault();
                    setTried(true);
                    if (wish) doing.mutate(wish, { onSuccess: close });
                    else toWrong();
                }}
            >
                <Choice named label={t('person.to')} value={kind} onChange={setKind} options={(['person', 'place', 'numbers'] as const).map((one) => ({ value: one, label: t(`person.to_${one}`) }))} />
                {kind === 'person' &&
                    (others.length ? (
                        <Field label={t('person.to_who')} wrong={tried && !who ? t('person.to_wrong') : null}>
                            {(field) => <Select id={field} value={who} placeholder={t('person.choose')} onChange={(value) => setWho(String(value))} options={others.map((one) => ({ value: one.id, label: one.name || one.id }))} />}
                        </Field>
                    ) : (
                        <p className='rustt-quiet'>{t('person.to_nobody')}</p>
                    ))}
                {kind === 'place' && (
                    <Field label={t('person.to_where')} wrong={tried && !wish ? t('person.to_wrong') : null}>
                        {(field) => <Select id={field} value={place} placeholder={t('person.choose')} onChange={(value) => setPlace(String(value))} options={places.map(([label], n) => ({ value: String(n), label }))} />}
                    </Field>
                )}
                {kind === 'numbers' && (
                    <div className='rustt-fields'>
                        <Field label='X' wrong={tried && !whole(x) ? t('person.to_wrong') : null}>{(field) => <Input id={field} dir='ltr' inputMode='numeric' value={x} onChange={(event) => setX(event.target.value)} />}</Field>
                        <Field label='Z' wrong={tried && !whole(z) ? t('person.to_wrong') : null}>{(field) => <Input id={field} dir='ltr' inputMode='numeric' value={z} onChange={(event) => setZ(event.target.value)} />}</Field>
                    </div>
                )}
                <p className='rustt-quiet'>{t(kind === 'person' ? 'person.to_about' : 'person.to_ground')}</p>
                <Wrong error={doing.error} />
            </form>
            <Dialog.Footer>
                <Shut busy={doing.isPending} />
                <Button type='submit' form='rustt-small' isLoading={doing.isPending}>{t('person.to_go')}</Button>
            </Dialog.Footer>
        </Box>
    );
}
