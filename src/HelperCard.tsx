import { Button, Card, toast, useServerPermission } from '@pterodactyl/sdk';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi, type Helper } from './api';
import { Dot, Sure, Wrong } from './ui';
import { useWords } from './words';

/** Our own small plugin in the game: what works without it, what it adds, and the buttons to put it in, renew it and take it out. */
export function HelperCard({ helper, state }: { helper: Helper; state: string }) {
    const { t } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const plugins = useServerPermission('ext.rusttools.plugins');
    const makes = useServerPermission('file.create');
    const writes = useServerPermission('file.update');
    const removes = useServerPermission('file.delete');
    const [asking, setAsking] = useState<'in' | 'out' | null>(null);
    const old = helper.there && helper.version !== helper.newest;
    const act = useMutation({
        mutationFn: (what: 'in' | 'out') => (what === 'in' ? api.post('/helper') : api.remove('/helper')),
        onSuccess: (_, what) => {
            toast.success(t(what === 'in' ? (state === 'running' ? 'helper.in_done' : 'helper.in_done_off') : 'helper.out_done'));
            setAsking(null);
            // The game needs a moment to compile it.
            for (const wait of [300, 8000]) setTimeout(() => void queries.invalidateQueries({ queryKey: api.key() }), wait);
        },
    });
    return (
        <Card title={t('helper.title')}>
            <div className='rustt-stack'>
                <p className='rustt-helper-state'>
                    <Dot tone={helper.there ? (old ? 'warn' : 'good') : 'off'} />
                    {t(helper.there ? (old ? 'helper.old' : 'helper.there') : 'helper.not_there')}
                </p>
                <p className='rustt-quiet'>{t('helper.about')}</p>
                <div className='rustt-with'>
                    <div>
                        <p className='rustt-label'>{t('helper.without')}</p>
                        <p className='rustt-quiet'>{t('helper.without_list')}</p>
                    </div>
                    <div>
                        <p className='rustt-label'>{t('helper.with')}</p>
                        <p className='rustt-quiet'>{t('helper.with_list')}</p>
                    </div>
                </div>
                {!helper.possible && <p className='rustt-quiet'>{t('helper.impossible')}</p>}
                {plugins && helper.possible && (
                    <div className='rustt-row-acts'>
                        {(!helper.there || old) && makes && writes && (
                            <Button onClick={() => setAsking('in')}>{t(old ? 'helper.renew' : 'helper.put')}</Button>
                        )}
                        {helper.there && removes && (
                            <Button.Text className='rustt-text' size='small' onClick={() => setAsking('out')}>
                                {t('helper.remove')}
                            </Button.Text>
                        )}
                    </div>
                )}
            </div>
            <Sure open={asking === 'in'} calm title={t(old ? 'helper.renew' : 'helper.put')} go={t(old ? 'helper.renew' : 'helper.put')} pending={act.isPending} error={act.error} onClose={() => setAsking(null)} onGo={() => act.mutate('in')}>
                {t('helper.put_ask')}
            </Sure>
            <Sure open={asking === 'out'} title={t('helper.remove')} go={t('helper.remove')} pending={act.isPending} error={act.error} onClose={() => setAsking(null)} onGo={() => act.mutate('out')}>
                {t('helper.remove_ask')}
            </Sure>
            {asking === null && <Wrong error={act.error} />}
        </Card>
    );
}
