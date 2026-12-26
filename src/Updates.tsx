import { Alert, Button, Card, Input, Select, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi, type RestartPlan, type Updates as Data } from './api';
import { minutes, Restart } from './Restart';
import { Choice, Dot, Field, Pending, Picks, toWrong, Wrong } from './ui';
import { apart, comma, exactly, useWords, when } from './words';
import { here, zones } from './zones';
import { Progress } from './wipes/Progress';
import type { Wipes } from './api';

/** The panel keeps "game 27502668, oxide 2.0.8159"; these are names, the same in every language. */
const named = (what: string) => what.replace(/\b(game|oxide|carbon)(?= \d)/g, (of) => ({ game: 'Rust', oxide: 'Oxide', carbon: 'Carbon' })[of]!);

export function Updates() {
    const { t, locale, problem } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const may = useServerPermission('ext.rusttools.updates');
    const [asking, setAsking] = useState(false);
    const data = useQuery({ queryKey: api.key('updates'), queryFn: () => api.get<Data>('/updates'), staleTime: 60_000, refetchOnWindowFocus: false });
    const wipes = useQuery({ queryKey: api.key('wipes'), queryFn: () => api.get<Wipes>('/wipes'), refetchInterval: (query) => (query.state.data?.running ? 2500 : false) });
    const again = useMutation({
        mutationFn: () => api.get<Data>('/updates?again=1'),
        onSuccess: (fresh) => {
            queries.setQueryData(api.key('updates'), fresh);
            void queries.invalidateQueries({ queryKey: api.key('state') });
        },
        onError: (error) => toast.error(problem(error)),
    });
    if (!data.data) return <Pending error={data.error} again={() => void data.refetch()} />;
    const { versions, state, start, history, waits, turn, bad } = data.data;
    const rows = (['game', 'oxide', 'carbon'] as const).flatMap((of) => (versions[of] ? [{ of, ...versions[of] }] : []));
    const old = rows.filter((one) => one.old);
    const running = wipes.data?.running;
    const date = (seconds: number) => new Date(seconds * 1000).toISOString();
    return (
        <div className='rustt-stack'>
            {running && <Progress wipe={running} may={may} />}
            <Card
                title={t('updates.title')}
                actions={
                    <Button size='small' isSecondary color='grey' isLoading={again.isPending} onClick={() => again.mutate()}>
                        {t('updates.look')}
                    </Button>
                }
            >
                <ul className='rustt-rows'>
                    {rows.map((one) => (
                        <li key={one.of} className='rustt-row'>
                            <div className='rustt-row-text'>
                                <span className='rustt-row-name'>
                                    <Dot tone={one.old ? 'warn' : one.is && one.newest ? 'good' : 'off'} />
                                    {t(`updates.of_${one.of}`)}
                                    <span className='rustt-quiet'>{t(one.old ? 'updates.old' : one.is && one.newest ? 'updates.newest' : 'updates.unknown')}</span>
                                </span>
                                <span className='rustt-quiet'>
                                    {one.is && <bdi>{t(one.of === 'game' ? 'updates.is_build' : 'updates.is', { version: apart(one.is) })}</bdi>}
                                    {one.newest && <bdi>{one.at ? t('updates.out', { version: apart(one.newest), when: when(date(one.at), locale) }) : t('updates.out_plain', { version: apart(one.newest) })}</bdi>}
                                </span>
                            </div>
                        </li>
                    ))}
                </ul>
                {old.length > 0 && start === false && old.some((one) => one.of === 'game') && <Alert type='warning'>{t('updates.no_start')}</Alert>}
                <div className='rustt-now'>
                    <div>
                        <p>{t(old.length ? 'updates.get' : 'restart.title')}</p>
                        <p className='rustt-quiet'>{t(state !== 'running' ? 'updates.off' : old.length ? 'updates.get_about' : 'restart.about')}</p>
                    </div>
                    {may && (
                        <Button isSecondary={!old.length} disabled={state !== 'running' || !!running} onClick={() => setAsking(true)}>
                            {t('restart.open')}
                        </Button>
                    )}
                </div>
            </Card>
            <Itself key={`restart ${JSON.stringify(data.data.restart)}`} data={data.data} may={may} waits={waits} />
            {data.data.mods && <Turn key={`plugins ${JSON.stringify(data.data.plugins)}`} data={data.data} may={may} />}
            {data.data.mods && turn && (
                <Card title={t('updates.turn_last')}>
                    <p>{exactly(date(turn.at), locale)}</p>
                    {turn.done.length > 0 && <p className='rustt-quiet'>{t('updates.turn_done', { names: apart(turn.done.join(comma(locale))) })}</p>}
                    {turn.back.length > 0 && <p className='rustt-wrong'>{t('updates.turn_back', { names: apart(turn.back.map((name) => `${name} ${bad[name] ?? ''}`.trim()).join(comma(locale))) })}</p>}
                </Card>
            )}
            <Card title={t('updates.history')}>
                {history.length === 0 ? (
                    <p className='rustt-none'>{t('updates.history_none')}</p>
                ) : (
                    <ul className='rustt-rows'>
                        {history.map((one) => (
                            <li key={one.id} className='rustt-row'>
                                <div className='rustt-row-text'>
                                    <span className='rustt-row-name'>
                                        <Dot tone={one.status === 'done' ? 'good' : one.status === 'failed' ? 'bad' : 'off'} />
                                        {exactly(one.finished ?? one.due, locale)}
                                        <span className='rustt-quiet'>{t(`status.${one.status}`)}</span>
                                    </span>
                                    <span className='rustt-quiet'>
                                        <bdi>{t('updates.by', { name: apart(one.by) })}</bdi>
                                        {one.for && <bdi>{t('updates.for', { what: apart(named(one.for)) })}</bdi>}
                                    </span>
                                    {one.status === 'failed' && <span className='rustt-wrong'>{t('updates.failed')}</span>}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
            {asking && <Restart why={old.length ? t('updates.get_about') : undefined} onClose={() => setAsking(false)} />}
        </div>
    );
}

const plain = (): RestartPlan => ({ on: false, what: ['game', 'framework'], when: 'empty', time: '05:00', zone: here(), minutes: [15, 5, 1], text: '', apart: 6 });

/** Restart by itself when something new is out. It acts with the rights of whoever saved it last. */
function Itself({ data, may, waits }: { data: Data; may: boolean; waits: Data['waits'] }) {
    const { t, locale } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const [first] = useState<RestartPlan>(() => (data.restart ? { ...data.restart, time: data.restart.time ?? '05:00', zone: data.restart.zone ?? here() } : { ...plain(), text: t('updates.text_first') }));
    const [plan, setPlan] = useState(first);
    const [tried, setTried] = useState(false);
    const set = (some: Partial<RestartPlan>) => setPlan((old) => ({ ...old, ...some }));
    const save = useMutation({
        mutationFn: (what: RestartPlan) => api.put('/updates', { restart: what }),
        onSuccess: () => {
            toast.success(t('updates.saved'));
            for (const one of ['updates', 'state']) void queries.invalidateQueries({ queryKey: api.key(one) });
        },
    });
    const wrong = { what: !plan.what.length, text: plan.minutes.length > 0 && !plan.text.trim(), time: plan.when === 'time' && !plan.time };
    const off = !may || data.rights.length > 0;
    return (
        <Card title={t('updates.itself')}>
            <form
                className='rustt-form'
                onSubmit={(event) => {
                    event.preventDefault();
                    setTried(true);
                    if (Object.values(wrong).some(Boolean)) toWrong();
                    else save.mutate(plan);
                }}
            >
                <Switch checked={plan.on} disabled={off} controlPosition='end' label={t('updates.itself_on')} description={t('updates.itself_about')} onChange={(on) => set({ on })} />
                {may && data.rights.length > 0 && <Alert type='info'>{t('form.rights', { rights: data.rights.join(', ') })}</Alert>}
                {data.restart?.on && waits && <p className='rustt-quiet'>{t(`updates.waits_${waits.do ? 'now' : (waits.why ?? 'none')}`, { when: waits.at ? exactly(new Date(waits.at * 1000).toISOString(), locale) : '', what: apart(named(waits.for)) })}</p>}
                {data.restart?.on && data.by && <p className='rustt-quiet'>{t('updates.saved_by', { name: apart(data.by) })}</p>}
                {plan.on && (
                    <>
                        <div className='rustt-field'>
                            <span className='rustt-label'>{t('updates.what')}</span>
                            <Picks label={t('updates.what')} options={(['game', 'framework'] as const).map((one) => ({ value: one, label: t(`updates.what_${one}`) }))} picked={plan.what} onChange={(what) => set({ what })} />
                            {tried && wrong.what && (
                                <p role='alert' className='rustt-wrong'>
                                    {t('updates.what_wrong')}
                                </p>
                            )}
                        </div>
                        <Choice label={t('updates.when')} value={plan.when} onChange={(value) => set({ when: value })} options={(['empty', 'time', 'now'] as const).map((one) => ({ value: one, label: t(`updates.when_${one}`), about: t(`updates.when_${one}_about`) }))} />
                        {plan.when === 'time' && <Clock time={plan.time ?? ''} zone={plan.zone ?? 'UTC'} wrong={tried && wrong.time} onChange={set} />}
                        <div className='rustt-field'>
                            <span className='rustt-label'>{t('restart.minutes')}</span>
                            <Picks label={t('restart.minutes')} options={minutes.map((one) => ({ value: one, label: t('form.minute', { count: one }) }))} picked={plan.minutes} onChange={(value) => set({ minutes: value })} />
                        </div>
                        {plan.minutes.length > 0 && (
                            <Field label={t('quick.text')} help={t('restart.text_help')} wrong={tried && wrong.text ? t('form.text_wrong') : null}>
                                {(id, about) => <Input id={id} aria-describedby={about} value={plan.text} maxLength={200} onChange={(event) => set({ text: event.target.value })} />}
                            </Field>
                        )}
                        <Field label={t('updates.apart')} help={t('updates.apart_about')}>
                            {(id, about) => <Select id={id} aria-describedby={about} value={plan.apart} onChange={(value) => set({ apart: Number(value) })} options={[...new Set([2, 6, 12, 24, 48, plan.apart])].sort((a, b) => a - b).map((one) => ({ value: one, label: t('updates.hours', { count: one }) }))} />}
                        </Field>
                    </>
                )}
                <Wrong error={save.error} />
                {JSON.stringify(plan) !== JSON.stringify(first) && (
                    <div>
                        <Button type='submit' isLoading={save.isPending}>
                            {t('save')}
                        </Button>
                    </div>
                )}
            </form>
        </Card>
    );
}

const Clock = ({ time, zone, wrong, onChange }: { time: string; zone: string; wrong: boolean; onChange: (some: { time?: string; zone?: string }) => void }) => {
    const { t } = useWords();
    return (
        <div className='rustt-fields'>
            <Field label={t('when.time')} wrong={wrong ? t('when.time_wrong') : null}>{(id, about) => <Input id={id} aria-describedby={about} type='time' value={time} onChange={(event) => onChange({ time: event.target.value.slice(0, 5) })} />}</Field>
            <Field label={t('when.zone')}>{(id) => <Select id={id} value={zone} onChange={(value) => onChange({ zone: String(value) })} options={zones(zone).map((one) => ({ value: one, label: one }))} />}</Field>
        </div>
    );
};

/** Plugins up to date once a day, for whoever wants that. */
function Turn({ data, may }: { data: Data; may: boolean }) {
    const { t } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const plugins = useServerPermission('ext.rusttools.plugins');
    const [first] = useState(data.plugins ?? { on: false, time: '05:00', zone: here() });
    const [plan, setPlan] = useState(first);
    const save = useMutation({
        mutationFn: () => api.put('/updates', { plugins: plan }),
        onSuccess: () => {
            toast.success(t('updates.saved'));
            void queries.invalidateQueries({ queryKey: api.key('updates') });
        },
    });
    return (
        <Card title={t('updates.plugins')}>
            <form
                className='rustt-form'
                onSubmit={(event) => {
                    event.preventDefault();
                    if (plan.time) save.mutate();
                }}
            >
                <Switch checked={plan.on} disabled={!may || !plugins} controlPosition='end' label={t('updates.plugins_on')} description={t('updates.plugins_about')} onChange={(on) => setPlan({ ...plan, on })} />
                {plan.on && <Clock time={plan.time} zone={plan.zone} wrong={!plan.time} onChange={(some) => setPlan({ ...plan, ...some })} />}
                <Wrong error={save.error} />
                {JSON.stringify(plan) !== JSON.stringify(first) && (
                    <div>
                        <Button type='submit' isLoading={save.isPending}>
                            {t('save')}
                        </Button>
                    </div>
                )}
            </form>
        </Card>
    );
}
