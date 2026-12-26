import { Button, Dialog } from '@pterodactyl/sdk';
import { useRef, useState } from 'react';
import { useApi } from '../api';
import { Box, Dot, Shut } from '../ui';
import { apart, useWords } from '../words';
import { Icon } from './Icon';
import { mark } from '../mark';

export interface Change {
    name: string;
    title: string;
    is: string;
    newest: string;
    icon: string | null;
}
type State = 'waits' | 'busy' | 'done' | 'failed';

/** Every plugin with a newer version, shown first with what changes, then updated one after the other. */
export function All({ plugins, onDone, onClose }: { plugins: Change[]; onDone: () => void; onClose: () => void }) {
    const { t, problem } = useWords();
    const api = useApi();
    // The list of the moment it was opened: while it runs, the list behind it changes.
    const [list] = useState(plugins);
    const [out, setOut] = useState<string[]>([]);
    const [states, setStates] = useState<Record<string, State>>({});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [runs, setRuns] = useState<'no' | 'yes' | 'over'>('no');
    const stop = useRef(false);
    const chosen = list.filter((one) => !out.includes(one.name));
    const go = async () => {
        setRuns('yes');
        for (const one of chosen) {
            if (stop.current) break;
            setStates((old) => ({ ...old, [one.name]: 'busy' }));
            try {
                await api.post(`/plugins/${one.name}/install`);
                setStates((old) => ({ ...old, [one.name]: 'done' }));
            } catch (error) {
                setStates((old) => ({ ...old, [one.name]: 'failed' }));
                setErrors((old) => ({ ...old, [one.name]: problem(error) }));
            }
        }
        setRuns('over');
        onDone();
    };
    return (
        <Box open onClose={() => { stop.current = true; onClose(); }} title={t('plugins.all_title')}>
            <div ref={mark} className='rustt-form'>
                <p className='rustt-quiet'>{t(runs === 'over' ? 'plugins.all_over' : 'plugins.all_about')}</p>
                <ul className='rustt-rows rustt-long' aria-live='polite'>
                    {list.map((one) => {
                        const state = states[one.name];
                        return (
                            <li key={one.name} className='rustt-row rustt-plugin'>
                                <Icon url={one.icon} />
                                <div className='rustt-row-text'>
                                    <span className='rustt-row-name'>
                                        {state && <Dot tone={state === 'done' ? 'good' : state === 'failed' ? 'bad' : 'busy'} />}
                                        <bdi>{one.title}</bdi>
                                        {state && state !== 'waits' && <span className='rustt-quiet'>{t(`plugins.all_${state}`)}</span>}
                                    </span>
                                    <span className='rustt-quiet rustt-number'>{t('plugins.all_change', { is: apart(one.is), newest: apart(one.newest) })}</span>
                                    {errors[one.name] && <span className='rustt-wrong'>{errors[one.name]}</span>}
                                </div>
                                {runs === 'no' && (
                                    <Button.Text className='rustt-text' size='small' onClick={() => setOut(out.includes(one.name) ? out.filter((name) => name !== one.name) : [...out, one.name])}>
                                        {t(out.includes(one.name) ? 'plugins.all_with' : 'plugins.all_without')}
                                    </Button.Text>
                                )}
                            </li>
                        );
                    })}
                </ul>
            </div>
            <Dialog.Footer>
                <Shut />
                {runs !== 'over' && (
                    <Button disabled={!chosen.length} isLoading={runs === 'yes'} onClick={() => void go()}>
                        {t('plugins.all_go', { count: chosen.length })}
                    </Button>
                )}
            </Dialog.Footer>
        </Box>
    );
}
