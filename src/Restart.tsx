import { Button, Dialog, Input, toast } from '@pterodactyl/sdk';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi } from './api';
import { mark } from './mark';
import { Box, Field, Picks, Shut, toWrong, Wrong } from './ui';
import { useWords } from './words';

export const minutes = [60, 30, 15, 10, 5, 1];

/** Restarts the server, with messages in the game before if people play. */
export function Restart({ why, onClose }: { why?: string; onClose: () => void }) {
    const { t } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const first = t('restart.text_first');
    const [picked, setPicked] = useState<number[]>([5, 1]);
    const [text, setText] = useState(first);
    const send = useMutation({
        mutationFn: () => api.post('/restart', { minutes: picked, text: picked.length ? text : '' }),
        onSuccess: () => {
            toast.success(t('restart.done'));
            for (const one of ['wipes', 'state', 'updates']) void queries.invalidateQueries({ queryKey: api.key(one) });
            onClose();
        },
    });
    const wrong = picked.length > 0 && !text.trim();
    return (
        <Box open onClose={onClose} title={t('restart.title')} dirty={text !== first} busy={send.isPending}>
            <form
                ref={mark}
                className='rustt-form'
                id='rustt-restart'
                onSubmit={(event) => {
                    event.preventDefault();
                    if (wrong) toWrong();
                    else send.mutate();
                }}
            >
                <p className='rustt-quiet'>{why ?? t('restart.about')}</p>
                <div className='rustt-field'>
                    <span className='rustt-label'>{t('restart.minutes')}</span>
                    <Picks label={t('restart.minutes')} options={minutes.map((one) => ({ value: one, label: t('form.minute', { count: one }) }))} picked={picked} onChange={setPicked} />
                    <p className='rustt-quiet'>{t('restart.none')}</p>
                </div>
                {picked.length > 0 && (
                    <Field label={t('quick.text')} help={t('restart.text_help')} wrong={wrong ? t('form.text_wrong') : null}>
                        {(id, about) => <Input id={id} aria-describedby={about} value={text} maxLength={200} onChange={(event) => setText(event.target.value)} />}
                    </Field>
                )}
                <Wrong error={send.error} />
            </form>
            <Dialog.Footer>
                <Shut busy={send.isPending} />
                <Button type='submit' form='rustt-restart' isLoading={send.isPending}>
                    {t('restart.go')}
                </Button>
            </Dialog.Footer>
        </Box>
    );
}
