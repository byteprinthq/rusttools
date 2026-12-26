import { Alert, Button, bytesToString, Card, Dialog, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useMutation, useQueries, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi, type Moved, type Plan, type Wipe, type Wipes as Data } from '../api';
import { Box, Dot, Pending, Shut, Sure, Wrong } from '../ui';
import { apart, exactly, useWords, when } from '../words';
import { Calendar, type Day } from './Calendar';
import { Form } from './Form';
import { mark } from '../mark';
import { Progress } from './Progress';
import { useRule } from './rule';

export function Wipes() {
    const { t, locale } = useWords();
    const api = useApi();
    const may = useServerPermission('ext.rusttools.wipe');
    const reads = useServerPermission('file.read');
    const wipes = may && reads;
    const [form, setForm] = useState<{ plan?: Plan; kind: 'now' | 'plan' } | null>(null);
    const list = useQuery({ queryKey: api.key('wipes'), queryFn: () => api.get<Data>('/wipes'), refetchInterval: (query) => (query.state.data?.running ? 2500 : 60_000) });
    const plans = list.data?.plans.filter((plan) => plan.on) ?? [];
    const dates = useQueries({
        queries: plans.map((plan) => ({ queryKey: api.key('dates', JSON.stringify(plan.rule), plan.next ?? ''), queryFn: () => api.post<{ dates: string[] }>('/plans/preview', { rule: plan.rule }), staleTime: 600_000 })),
    });
    if (!list.data) return <Pending error={list.error} again={() => void list.refetch()} />;
    const { running, history, limits } = list.data;
    const full = limits.wipes > 0 && limits.wiped >= limits.wipes;
    const more = list.data.plans.length < limits.plans;
    const days: Day[] = [
        ...plans.flatMap((plan, n) => (dates[n]?.data?.dates ?? []).map((at) => ({ at, kind: plan.kind, past: false }))),
        ...history.filter((one) => one.status === 'done' && one.finished && one.kind !== 'back').map((one) => ({ at: one.finished!, kind: one.kind as Plan['kind'], past: true })),
    ];

    return (
        <div className='rustt-stack'>
            {running && <Progress wipe={running} may={may} />}
            <div className='rustt-two'>
                <Card
                    className='rustt-plans'
                    title={t('plans.title')}
                    actions={
                        wipes ? (
                            <Button size='small' isSecondary disabled={!more} onClick={() => setForm({ kind: 'plan' })}>
                                {t('plans.add')}
                            </Button>
                        ) : undefined
                    }
                >
                    {list.data.plans.length === 0 ? (
                        <p className='rustt-none'>{t('plans.none')}</p>
                    ) : (
                        <ul className='rustt-rows'>
                            {list.data.plans.map((plan) => (
                                <PlanRow key={plan.id} plan={plan} may={wipes} edit={() => setForm({ kind: 'plan', plan })} />
                            ))}
                        </ul>
                    )}
                    {limits.plans < 20 && <p className='rustt-quiet'>{limits.plans === 0 ? t('plans_none') : more ? t('plans.used', { num: list.data.plans.length, most: limits.plans }) : t('plans_full', { num: list.data.plans.length, most: limits.plans })}</p>}
                    {list.data.plans.length > 1 && <p className='rustt-quiet'>{t('plans.same_day')}</p>}
                    {wipes && (
                        <div className='rustt-now'>
                            <div>
                                <p>{t('now.title')}</p>
                                <p className='rustt-quiet'>{t('now.about')}</p>
                                {limits.wipes > 0 && (
                                    <p className='rustt-quiet'>{full && limits.free ? t('wipes_full', { most: limits.wipes, when: when(limits.free, locale) }) : t('now.used', { num: limits.wiped, most: limits.wipes })}</p>
                                )}
                            </div>
                            <Button color='red' isSecondary disabled={!!running || full} onClick={() => setForm({ kind: 'now' })}>
                                {t('now.open')}
                            </Button>
                        </div>
                    )}
                </Card>
                <Calendar days={days} />
            </div>
            <History history={history} keeps={list.data.keeps} may={may && !running} />
            {form && <Form {...form} onClose={() => setForm(null)} />}
        </div>
    );
}

function PlanRow({ plan, may, edit }: { plan: Plan; may: boolean; edit: () => void }) {
    const { t, locale, problem } = useWords();
    const say = useRule();
    const api = useApi();
    const queries = useQueryClient();
    const [removing, setRemoving] = useState(false);
    const [looking, setLooking] = useState(false);
    const reads = useServerPermission('file.read');
    const again = () => queries.invalidateQueries({ queryKey: api.key('wipes') });
    const turn = useMutation({
        mutationFn: (on: boolean) => api.put(`/plans/${plan.id}`, { ...plan, ...plan.wants, on }),
        onError: (error) => toast.error(problem(error)),
        onSettled: again,
    });
    const remove = useMutation({
        mutationFn: () => api.remove(`/plans/${plan.id}`),
        onSuccess: () => {
            setRemoving(false);
            void again();
        },
    });
    return (
        <li className='rustt-row rustt-plan'>
            <div className='rustt-row-text'>
                <span className='rustt-row-name'>
                    <span aria-hidden className={`rustt-mark rustt-mark-${plan.kind}`} />
                    {t(`kinds.${plan.kind}`)}
                </span>
                <span className='rustt-quiet'>{say(plan.rule)}</span>
                {plan.next && (
                    <span className='rustt-quiet' title={when(plan.next, locale)}>
                        {t('plans.next', { when: exactly(plan.next, locale) })}
                    </span>
                )}
                {plan.note && <span className='rustt-wrong'>{t(`notes.${plan.note}`)}</span>}
            </div>
            {looking && <Today plan={plan} onClose={() => setLooking(false)} />}
            <div className='rustt-row-acts'>
                {reads && (
                    <Button.Text className='rustt-text' size='small' onClick={() => setLooking(true)}>
                        {t('plans.look')}
                    </Button.Text>
                )}
                {may && (
                    <>
                        <Button.Text className='rustt-text' size='small' onClick={edit}>
                            {t('edit')}
                        </Button.Text>
                        <Button.Text className='rustt-text' size='small' onClick={() => setRemoving(true)}>
                            {t('delete')}
                        </Button.Text>
                        <Switch checked={turn.isPending ? turn.variables : plan.on} disabled={turn.isPending} onChange={(on) => turn.mutate(on)} aria-label={t('plans.on')} />
                    </>
                )}
            </div>
            <Sure open={removing} onClose={() => setRemoving(false)} title={t('plans.remove')} go={t('delete')} pending={remove.isPending} error={remove.error} onGo={() => remove.mutate()}>
                {t('plans.remove_ask')}
            </Sure>
        </li>
    );
}

const tones = { done: 'good', failed: 'bad', cancelled: 'off', skipped: 'warn', running: 'busy' } as const;

function History({ history, keeps, may }: { history: Wipe[]; keeps: Data['keeps']; may: boolean }) {
    const { t, locale, problem } = useWords();
    const [back, setBack] = useState<Wipe | null>(null);
    const [forget, setForget] = useState<Wipe | null>(null);
    const api = useApi();
    const queries = useQueryClient();
    const mend = useMutation({
        mutationFn: (id: number) => api.post(`/wipes/${id}/mend`),
        onError: (error) => toast.error(problem(error)),
        onSettled: () => queries.invalidateQueries({ queryKey: api.key('wipes') }),
    });
    return (
        <Card className='rustt-history' title={t('history.title')}>
            {history.length === 0 ? (
                <p className='rustt-none'>{t('history.none')}</p>
            ) : (
                <ul className='rustt-rows'>
                    {history.map((one) => (
                        <li key={one.id} className='rustt-row'>
                            <div className='rustt-row-text'>
                                <span className='rustt-row-name'>
                                    <Dot tone={one.note && one.status === 'done' ? 'warn' : tones[one.status]} />
                                    {t(`kinds.${one.kind}`)}
                                    <span className='rustt-quiet'>{t(`status.${one.status}`)}</span>
                                </span>
                                <span className='rustt-quiet' title={exactly(one.finished ?? one.due, locale)}>
                                    {t(one.planned ? 'history.planned' : 'history.by', { when: when(one.finished ?? one.due, locale), name: apart(one.by) })}
                                </span>
                                {one.to && (one.to.seed !== one.from?.seed || one.to.size !== one.from?.size || one.to.url !== one.from?.url) && (
                                    <span className='rustt-quiet'>{one.to.url ? t('history.own') : t('history.seed', { seed: one.to.seed ?? '?', size: one.to.size ?? '?' })}</span>
                                )}
                                {one.note && <span className={one.status === 'done' || one.status === 'skipped' ? 'rustt-quiet' : 'rustt-wrong'}>{t(`notes.${one.note}`)}</span>}
                                {one.without && <span className='rustt-quiet'>{t('history.without')}</span>}
                                {one.kept && one.status === 'done' && one.finished && (
                                    <span className='rustt-quiet'>{t('history.until', { when: exactly(new Date(new Date(one.finished).getTime() + keeps.days * 86_400_000).toISOString(), locale), copies: keeps.copies })}</span>
                                )}
                                {one.left.length > 0 && (
                                    <span className='rustt-quiet'>
                                        {t('history.left', { names: apart(one.left.slice(0, 6).join(', ')) })} {one.left.length > 6 && t('history.more', { count: one.left.length - 6 })}
                                    </span>
                                )}
                                {(one.files.length > 0 || one.left.length > 6 || one.backup) && (
                                    <details className='rustt-more'>
                                        <summary>{t('history.files', { count: one.files.length })}</summary>
                                        <ul className='rustt-files'>
                                            <Files files={one.files} />
                                        </ul>
                                        {one.folder && <p className='rustt-quiet'>{t('history.folder', { folder: apart(one.folder) })}</p>}
                                        {one.left.length > 6 && <p className='rustt-quiet'>{t('history.left', { names: apart(one.left.join(', ')) })}</p>}
                                        {one.freed && <p className='rustt-quiet'>{t('history.freed', { name: apart(one.freed) })}</p>}
                                        {one.backup && <p className='rustt-quiet'>{t('history.backup', { name: apart(one.backup) })}</p>}
                                    </details>
                                )}
                            </div>
                            {may && one.kept && one.note === 'stuck' && (
                                <Button size='small' isSecondary isLoading={mend.isPending} onClick={() => mend.mutate(one.id)}>
                                    {t('history.mend')}
                                </Button>
                            )}
                            {may && one.kept && one.status === 'done' && (
                                <div className='rustt-row-acts'>
                                    <Button.Text className='rustt-text' size='small' onClick={() => setForget(one)}>
                                        {t('forget.open')}
                                    </Button.Text>
                                    <Button size='small' isSecondary onClick={() => setBack(one)}>
                                        {t('back.open')}
                                    </Button>
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {back && <Back wipe={back} onClose={() => setBack(null)} />}
            {forget && <Forget wipe={forget} onClose={() => setForget(null)} />}
        </Card>
    );
}

/** The list scrolls, so it says first how many there are. */
function Count({ files }: { files: Moved[] }) {
    const { t } = useWords();
    return <p className='rustt-quiet'>{t('what.found', { count: files.length, size: apart(bytesToString(files.reduce((all, one) => all + one.size, 0))) })}</p>;
}

function Files({ files }: { files: Moved[] }) {
    const { t } = useWords();
    return files.map((file, n) => (
        <li key={n}>
            <bdi>{file.name}</bdi>
            <span>
                {file.new && `${t('history.new')} `}
                {file.size ? bytesToString(file.size) : ''}
            </span>
        </li>
    ));
}

/** What a plan would move if it were due now. The server works it out in the same way as on the day itself. */
function Today({ plan, onClose }: { plan: Plan; onClose: () => void }) {
    const { t } = useWords();
    const api = useApi();
    const look = useQuery({ queryKey: api.key('today', plan.id), queryFn: () => api.get<{ files: Moved[]; left: string[] }>(`/plans/${plan.id}/look`), gcTime: 0, staleTime: 0 });
    return (
        <Box open onClose={onClose} title={t('plans.look')} description={t('plans.look_about')}>
            <div ref={mark} className='rustt-form'>
                {!look.data ? (
                    <Pending error={look.isFetching ? null : look.error} again={() => void look.refetch()} />
                ) : (
                    <>
                        {look.data.files.length === 0 ? (
                            <p className='rustt-none'>{t('plans.look_none')}</p>
                        ) : (
                            <>
                                <Count files={look.data.files} />
                                <ul className='rustt-files rustt-long' tabIndex={0} aria-label={t('plans.look')}>
                                    <Files files={look.data.files.map((one) => ({ ...one, new: false }))} />
                                </ul>
                            </>
                        )}
                        {look.data.left.length > 0 && <p className='rustt-quiet'>{t('plans.look_left', { names: apart(look.data.left.join(', ')) })}</p>}
                    </>
                )}
            </div>
            <Dialog.Footer>
                <Shut />
            </Dialog.Footer>
        </Box>
    );
}

function Back({ wipe, onClose }: { wipe: Wipe; onClose: () => void }) {
    const { t, locale } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const saves = useServerPermission('backup.create');
    const [backup, setBackup] = useState(false);
    const [start, setStart] = useState(true);
    const look = useQuery({ queryKey: api.key('back', wipe.id), queryFn: () => api.get<{ files: Moved[]; left: string[]; backup: 'free' | 'full' | 'off' }>(`/wipes/${wipe.id}/back`), gcTime: 0, staleTime: 0, refetchOnWindowFocus: false });
    const go = useMutation({
        mutationFn: () => api.post(`/wipes/${wipe.id}/back`, { backup, start, seen: look.data!.files.map((one) => one.name) }),
        onSuccess: () => {
            void queries.invalidateQueries({ queryKey: api.key('wipes') });
            onClose();
        },
    });
    return (
        <Box open busy={go.isPending} onClose={onClose} title={t('back.title')} description={t('back.about', { when: exactly(wipe.finished ?? wipe.due, locale) })}>
            <div ref={mark} className='rustt-form'>
                <Alert type='info'>{t('back.keeps')}</Alert>
                {!look.data ? (
                    <Pending error={look.isFetching ? null : look.error} again={() => void look.refetch()} />
                ) : (
                    <div className='rustt-field'>
                        <span className='rustt-label'>{t('back.files')}</span>
                        {look.data.files.length === 0 ? (
                            <p className='rustt-quiet'>{t('back.none')}</p>
                        ) : (
                            <>
                                <Count files={look.data.files} />
                                <ul className='rustt-files rustt-long' tabIndex={0} aria-label={t('back.files')}>
                                    <Files files={look.data.files.map((one) => ({ ...one, new: false }))} />
                                </ul>
                            </>
                        )}
                        {look.data.left.length > 0 && <p className='rustt-quiet'>{t('plans.look_left', { names: apart(look.data.left.join(', ')) })}</p>}
                    </div>
                )}
                {saves && look.data && (
                    <Switch
                        checked={backup}
                        disabled={look.data.backup !== 'free'}
                        onChange={setBackup}
                        label={t('form.backup')}
                        description={t(look.data.backup === 'free' ? 'form.backup_about' : look.data.backup === 'full' ? 'back.room' : 'form.backup_off')}
                        controlPosition='end'
                    />
                )}
                <Switch checked={start} onChange={setStart} label={t('form.start')} controlPosition='end' />
                <Wrong error={go.error} />
            </div>
            <Dialog.Footer>
                <Shut busy={go.isPending} />
                <Button disabled={!look.data} isLoading={go.isPending} onClick={() => go.mutate()}>
                    {t('back.go')}
                </Button>
            </Dialog.Footer>
        </Box>
    );
}

function Forget({ wipe, onClose }: { wipe: Wipe; onClose: () => void }) {
    const { t } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const go = useMutation({
        mutationFn: () => api.remove(`/wipes/${wipe.id}`),
        onSuccess: () => {
            void queries.invalidateQueries({ queryKey: api.key('wipes') });
            onClose();
        },
    });
    return (
        <Sure open onClose={onClose} title={t('forget.title')} go={t('forget.go')} pending={go.isPending} error={go.error} onGo={() => go.mutate()}>
            {t('forget.about', { size: apart(bytesToString(wipe.files.reduce((all, one) => all + one.size, 0))) })}
        </Sure>
    );
}
