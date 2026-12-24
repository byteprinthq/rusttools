import { Button, Dialog, Input, toast } from '@pterodactyl/sdk';
import { useMutation } from '@tanstack/react-query';
import { MessageSquare, Moon, Save, Sun } from 'lucide-react';
import { useState } from 'react';
import { useApi } from './api';
import { Box, Field, Shut, Sure, toWrong, Wrong } from './ui';
import { useWords } from './words';

const buttons = [
    ['save', Save],
    ['say', MessageSquare],
    ['day', Sun],
    ['night', Moon],
] as const;

/** One press each. Changing the time of day touches everybody who plays, so it asks first. */
export function Quick() {
    const { t, problem } = useWords();
    const api = useApi();
    const [asking, setAsking] = useState<'say' | 'day' | 'night' | null>(null);
    const [text, setText] = useState('');
    const [tried, setTried] = useState(false);
    const act = useMutation({
        mutationFn: (what: { do: string; text?: string }) => api.post('/quick', what),
        onSuccess: (_, what) => {
            toast.success(t(`quick.${what.do}_done`));
            setAsking(null);
            setText('');
        },
        onError: (error, what) => {
            if (what.do === 'save') toast.error(problem(error));
        },
    });
    const close = () => {
        setAsking(null);
        setText('');
        setTried(false);
        act.reset();
    };

    return (
        <div role='group' aria-label={t('quick.title')} className='rustt-quick'>
            {buttons.map(([what, Icon]) => (
                <button key={what} type='button' disabled={act.isPending} onClick={() => (what === 'save' ? act.mutate({ do: 'save' }) : setAsking(what))}>
                    <Icon aria-hidden />
                    {t(`quick.${what}`)}
                </button>
            ))}
            <Box open={asking === 'say'} onClose={close} title={t('quick.say')} dirty={text.trim() !== ''} busy={act.isPending}>
                <form
                    className='rustt-form'
                    id='rustt-ask'
                    onSubmit={(event) => {
                        event.preventDefault();
                        setTried(true);
                        if (text.trim()) act.mutate({ do: 'say', text });
                        else toWrong();
                    }}
                >
                    <Field label={t('quick.text')} help={t('quick.text_help')} wrong={tried && !text.trim() ? t('stops.empty') : null}>
                        {(id, about) => <Input id={id} aria-describedby={about} value={text} maxLength={200} autoFocus onChange={(event) => setText(event.target.value)} />}
                    </Field>
                    <Wrong error={act.error} />
                </form>
                <Dialog.Footer>
                    <Shut busy={act.isPending} />
                    <Button type='submit' form='rustt-ask' isLoading={act.isPending}>
                        {t('quick.send')}
                    </Button>
                </Dialog.Footer>
            </Box>
            <Sure open={asking === 'day' || asking === 'night'} onClose={close} title={t(asking === 'night' ? 'quick.night' : 'quick.day')} go={t('quick.yes')} pending={act.isPending} error={act.error} onGo={() => act.mutate({ do: asking! })}>
                {t(asking === 'night' ? 'quick.night_ask' : 'quick.day_ask')}
            </Sure>
        </div>
    );
}
