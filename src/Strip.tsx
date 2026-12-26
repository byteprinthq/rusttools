import { Button, bytesToString, toast, useServerPermission } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { RotateCw } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useApi, type Fault, type State } from './api';
import { Restart } from './Restart';
import { Dot, Plain } from './ui';
import { apart, number, useWords, when } from './words';

export const useDesk = () => {
    const api = useApi();
    // Half a minute, and only while somebody looks. It asks the console nothing.
    return useQuery({ queryKey: api.key('state'), queryFn: () => api.get<State>('/state'), refetchInterval: 30_000, staleTime: 10_000 });
};

/** Asks the game itself: one line in its console. By a press, and once when the page opens and nothing newer than five minutes is known. */
export function useLook(desk: State | undefined) {
    const { t, problem } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const console = useServerPermission('control.console');
    const look = useMutation({
        mutationFn: async (_: boolean) => api.get<{ info: State['info'] }>('/state/now'),
        onSuccess: ({ info }) => queries.setQueryData(api.key('state'), (old: State | undefined) => old && { ...old, info }),
        onError: (error, byHand) => {
            if (byHand) toast.error(problem(error), { description: t('strip.silent') });
        },
    });
    const once = useRef(false);
    const { mutate } = look;
    const need = console && desk?.state === 'running' && desk.machine.uptime > 60 && (!desk.info || Date.now() / 1000 - desk.info.at > 300);
    useEffect(() => {
        if (!need || once.current) return;
        once.current = true;
        mutate(false);
    }, [need, mutate]);
    return { look, may: console && desk?.state === 'running' };
}

const tones: Record<string, 'good' | 'busy' | 'off'> = { running: 'good', starting: 'busy', stopping: 'busy', offline: 'off' };
const soon = (seconds: number, locale: string) => when(new Date(seconds * 1000).toISOString(), locale);

/** On top of every part: how the server is, and what is wrong with a way to put it right. */
export function Strip({ desk, go }: { desk: State; go: (part: string) => void }) {
    const { t, locale } = useWords();
    const { look, may } = useLook(desk);
    const { info, machine } = desk;
    const on = desk.state === 'running';
    const share = machine.memory_most > 0 ? Math.round((machine.memory / machine.memory_most) * 100) : null;
    const facts: [string, string, string?][] = [];
    if (on && info) facts.push([t('strip.people'), t('strip.of', { num: number(info.people, locale), most: number(info.most, locale) }), info.queued ? t('strip.queued', { count: info.queued }) : undefined]);
    if (on && info) facts.push([t('strip.frames'), number(info.frames, locale)]);
    if (on) facts.push([t('strip.memory'), bytesToString(machine.memory), share === null ? undefined : t('strip.percent', { num: share })]);
    const wiped = (on ? info?.wiped : null) ?? desk.wiped;
    if (wiped) facts.push([t('strip.wiped'), soon(wiped, locale)]);
    if (desk.next) facts.push([t('strip.next'), soon(desk.next.at, locale)]);
    return (
        <section className='rustt-strip' aria-label={t('strip.title')}>
            <div className='rustt-strip-line'>
                <p className='rustt-strip-state'>
                    <Dot tone={tones[desk.state] ?? 'off'} />
                    {t(`strip.${tones[desk.state] ? desk.state : 'offline'}`)}
                </p>
                <dl>
                    {facts.map(([name, value, more], n) => (
                        <div key={n}>
                            <dt>{name}</dt>
                            <dd>
                                {value} {more && <span className='rustt-quiet'>{more}</span>}
                            </dd>
                        </div>
                    ))}
                </dl>
                {may && (
                    <Plain label={t('strip.look')} disabled={look.isPending} data-turns={look.isPending || undefined} onClick={() => look.mutate(true)}>
                        <RotateCw aria-hidden />
                    </Plain>
                )}
            </div>
            {desk.faults.length > 0 && (
                <ul className='rustt-faults'>
                    {desk.faults.map((one) => (
                        <FaultRow key={one.what} fault={one} go={go} />
                    ))}
                </ul>
            )}
        </section>
    );
}

const heavy = new Set(['disk_full', 'wipe_failed', 'restart_failed', 'plugins', 'plan_off', 'updates_rights']);

function FaultRow({ fault, go }: { fault: Fault; go: (part: string) => void }) {
    const { t } = useWords();
    const [asking, setAsking] = useState(false);
    const about = Object.fromEntries(Object.entries(fault.about).map(([key, value]) => [key, typeof value === 'string' ? apart(value) : value]));
    return (
        <li>
            <p>
                <Dot tone={heavy.has(fault.what) ? 'bad' : 'warn'} />
                <span>{t(`faults.${fault.what}`, about)}</span>
            </p>
            {fault.way && (
                <Button.Text className='rustt-text' size='small' onClick={() => (fault.way === 'restart' ? setAsking(true) : go(fault.way === 'figures' ? 'overview' : fault.way!))}>
                    {t(`faults.way_${fault.way}`)}
                </Button.Text>
            )}
            {asking && <Restart onClose={() => setAsking(false)} />}
        </li>
    );
}
