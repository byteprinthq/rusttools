import { Button, Card, cn } from '@pterodactyl/sdk';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { useApi, type Wipe } from '../api';
import { Wrong } from '../ui';
import { apart, exactly, useWords, when } from '../words';

export function Progress({ wipe, may }: { wipe: Wipe; may: boolean }) {
    const { t, locale } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const cancel = useMutation({ mutationFn: () => api.post(`/wipes/${wipe.id}/cancel`), onSettled: () => queries.invalidateQueries({ queryKey: api.key('wipes') }) });
    const place = wipe.steps.indexOf(wipe.step);
    return (
        <Card className='rustt-progress' title={t('progress.title', { kind: t(`kinds.${wipe.kind}`) })}>
            {wipe.step === 'wait' && (
                <p className='rustt-quiet' title={exactly(wipe.due, locale)}>
                    {t('progress.waits', { when: when(wipe.due, locale) })}
                </p>
            )}
            <ol className='rustt-steps' aria-live='polite'>
                {wipe.steps.map((step, n) => (
                    <li key={step} aria-current={n === place ? 'step' : undefined} data-later={n > place || undefined}>
                        <span aria-hidden className={cn('rustt-dot', n < place ? 'rustt-dot-good' : n === place ? 'rustt-dot-busy' : 'rustt-dot-off')} />
                        {t(`steps.${step}`)}
                    </li>
                ))}
            </ol>
            {wipe.ends && (
                <p>
                    <Left at={wipe.ends.at} /> <span className='rustt-quiet'>{t(`progress.then_${wipe.ends.then}`)}</span>
                </p>
            )}
            <div className='rustt-bar'>
                <p className='rustt-quiet'>{t('progress.leave', { name: apart(wipe.by) })}</p>
                {may && wipe.cancel && (
                    <Button isSecondary color='grey' isLoading={cancel.isPending || wipe.cancelling} onClick={() => cancel.mutate()}>
                        {t('progress.cancel')}
                    </Button>
                )}
            </div>
            <Wrong error={cancel.error} />
        </Card>
    );
}

/** Counts down by itself; a screen reader is not told every second. */
function Left({ at }: { at: string }) {
    const { t } = useWords();
    const [now, setNow] = useState(Date.now);
    useEffect(() => {
        const clock = setInterval(() => setNow(Date.now()), 1000);
        return () => clearInterval(clock);
    }, []);
    const seconds = Math.max(0, Math.round((new Date(at).getTime() - now) / 1000));
    return <span className='rustt-number'>{t('progress.left', { time: apart(`${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`) })}</span>;
}
