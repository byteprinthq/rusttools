import { bytesToString, Card, PanelLink, Switch, toast, useCurrentServerRequired, useServerPermission } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { useApi, type Figures, type State } from './api';
import { Chart, type Line } from './Chart';
import { useDesk } from './Strip';
import { Fact, Pending, Wrong } from './ui';
import { apart, exactly, lasted, number, useWords, when } from './words';
import { Progress } from './wipes/Progress';

const ranges = [24, 72, 168, 720, 1440] as const;

export function Overview() {
    const { t, locale } = useWords();
    const desk = useDesk();
    const wipe = useServerPermission('ext.rusttools.wipe');
    const updates = useServerPermission('ext.rusttools.updates');
    if (!desk.data) return <Pending error={desk.error} again={() => void desk.refetch()} />;
    const { info, machine, running, map } = desk.data;
    const on = desk.data.state === 'running';
    const date = (seconds: number) => new Date(seconds * 1000).toISOString();
    return (
        <div className='rustt-stack'>
            {running && <Progress wipe={running} may={running.kind === 'restart' ? updates : wipe} />}
            <div className='rustt-two'>
                <Card title={t('now_card.title')}>
                    {on && info ? (
                        <>
                            <dl className='rustt-facts'>
                                <Fact name={t('strip.people')}>
                                    {t('strip.of', { num: number(info.people, locale), most: number(info.most, locale) })}
                                    {(info.joining > 0 || info.queued > 0) && <span className='rustt-quiet rustt-line'>{t('now_card.coming', { joining: number(info.joining, locale), queued: number(info.queued, locale) })}</span>}
                                </Fact>
                                <Fact name={t('strip.frames')}>
                                    {number(info.frames, locale)}
                                    <span className='rustt-quiet rustt-line'>{t('now_card.frames_about')}</span>
                                </Fact>
                                <Fact name={t('now_card.things')}>{number(info.things, locale)}</Fact>
                                <Fact name={t('now_card.net')}>{t('now_card.in_out', { in: apart(`${bytesToString(info.in)}/s`), out: apart(`${bytesToString(info.out)}/s`) })}</Fact>
                                <Fact name={t('now_card.uptime')}>{lasted(info.uptime, locale)}</Fact>
                                {info.version && (
                                    <Fact name={t('now_card.version')}>
                                        <bdi dir='ltr'>{info.version}</bdi>
                                    </Fact>
                                )}
                            </dl>
                            <p className='rustt-quiet'>{t('now_card.at', { when: when(date(info.at), locale) })}</p>
                        </>
                    ) : (
                        <p className='rustt-none'>{t(on ? 'now_card.unknown' : 'now_card.off')}</p>
                    )}
                </Card>
                <Card title={t('world.title')}>
                    <dl className='rustt-facts'>
                        {map?.url ? (
                            <Fact name={t('world.map')}>
                                <bdi dir='ltr'>{map.url}</bdi>
                            </Fact>
                        ) : (
                            <>
                                {info?.map && <Fact name={t('world.map')}><bdi>{info.map}</bdi></Fact>}
                                {map?.seed && <Fact name={t('map.seed')}><bdi className='rustt-number'>{map.seed}</bdi></Fact>}
                                {map?.size && <Fact name={t('map.size')}><bdi className='rustt-number'>{map.size}</bdi></Fact>}
                            </>
                        )}
                        {(info?.wiped ?? desk.data.wiped) && <Fact name={t('strip.wiped')}>{exactly(date((info?.wiped ?? desk.data.wiped)!), locale)}</Fact>}
                        <Fact name={t('strip.next')}>{desk.data.next ? `${exactly(date(desk.data.next.at), locale)}` : t('world.none')}</Fact>
                        <Fact name={t('strip.memory')}><Share value={machine.memory} most={machine.memory_most} /></Fact>
                        <Fact name={t('world.disk')}><Share value={machine.disk} most={machine.disk_most} /></Fact>
                        <Fact name={t('world.cpu')}>{t('strip.percent', { num: number(machine.cpu, locale) })}</Fact>
                    </dl>
                </Card>
            </div>
            <Past desk={desk.data} />
        </div>
    );
}

function Share({ value, most }: { value: number; most: number }) {
    const { t } = useWords();
    if (!most) return <>{bytesToString(value)}</>;
    const part = Math.min(1, value / most);
    return (
        <>
            {t('strip.of', { num: apart(bytesToString(value)), most: apart(bytesToString(most)) })}
            <span className='rustt-meter' data-tone={part > 0.94 ? 'bad' : part > 0.85 ? 'warn' : 'plain'} aria-hidden>
                <span style={{ transform: `scaleX(${part})` }} />
            </span>
        </>
    );
}

/** The figures of the game over days. They are kept only when somebody switched that on. */
function Past({ desk }: { desk: State }) {
    const { t, locale } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const { identifier } = useCurrentServerRequired().attributes;
    const may = useServerPermission('ext.rusttools.updates');
    const console = useServerPermission('control.console');
    const [hours, setHours] = useState<(typeof ranges)[number]>(24);
    const past = useQuery({ queryKey: api.key('figures', String(hours)), queryFn: () => api.get<Figures>(`/figures?hours=${hours}`), enabled: desk.figures, refetchInterval: 300_000, placeholderData: (old) => old });
    const keep = useMutation({
        mutationFn: (on: boolean) => api.put('/figures', { on }),
        onSuccess: (_, on) => {
            toast.success(t(on ? 'figures.on_done' : 'figures.off_done', { num: 60 }));
            void queries.invalidateQueries({ queryKey: api.key('state') });
        },
    });
    const points = past.data?.points ?? [];
    const to = useMemo(() => Math.floor(Date.now() / 1000), [past.dataUpdatedAt]); // eslint-disable-line
    const same = { points, step: past.data?.step ?? 300, from: to - hours * 3600, to };
    const lines = useMemo(() => {
        const line = (at: Line['at'], name: string): Line[] => [{ at, name }];
        return { people: line(1, ''), frames: line(2, ''), things: line(3, ''), memory: line(4, ''), net: [{ at: 6, name: t('figures.out') }, { at: 5, name: t('figures.in') }] as Line[] };
    }, [t]);
    const plain = (value: number) => number(value, locale);
    return (
        <Card title={t('figures.title')}>
            <div className='rustt-stack'>
                <Switch checked={desk.figures} disabled={!may || !console || keep.isPending} controlPosition='end' label={t('figures.keep')} description={t('figures.keep_about', { every: 5, days: 60 })} onChange={(on) => keep.mutate(on)} />
                <Wrong error={keep.error} />
                {desk.figures && (
                    <>
                        <div className='rustt-picks' role='group' aria-label={t('figures.range')}>
                            {ranges.map((one) => (
                                <button key={one} type='button' aria-pressed={hours === one} onClick={() => setHours(one)}>
                                    {t(`figures.hours_${one}`)}
                                </button>
                            ))}
                        </div>
                        {past.data ? (
                            <div className='rustt-charts' aria-busy={past.isPlaceholderData}>
                                <Chart title={t('strip.people')} lines={lines.people} say={plain} {...same} />
                                <Chart title={t('strip.frames')} lines={lines.frames} say={plain} {...same} />
                                <Chart title={t('now_card.things')} lines={lines.things} say={plain} {...same} />
                                <Chart title={t('figures.memory')} lines={lines.memory} say={(value) => bytesToString(value * 1048576)} {...same} />
                                <Chart title={t('now_card.net')} lines={lines.net} say={(value) => `${bytesToString(value)}/s`} {...same} />
                            </div>
                        ) : (
                            <Pending error={past.error} again={() => void past.refetch()} />
                        )}
                    </>
                )}
                {desk.insights && (
                    <p className='rustt-quiet'>
                        {t('figures.insights')}{' '}
                        <PanelLink className='rustt-link' destination={{ extension: 'insights', screen: 'main', params: { id: identifier } }}>
                            {t('figures.insights_open')}
                        </PanelLink>
                    </p>
                )}
            </div>
        </Card>
    );
}
