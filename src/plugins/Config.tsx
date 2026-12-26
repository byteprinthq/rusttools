import { createPortal } from 'react-dom';
import { Button, Dialog, Input, Switch, TextArea, toast, useServerPermission } from '@pterodactyl/sdk';
import { useMutation, useQuery } from '@tanstack/react-query';
import { Minus, Plus } from 'lucide-react';
import { useEffect, useId, useState } from 'react';
import { useApi } from '../api';
import { Box, Pending, Plain, Shut, Wrong } from '../ui';
import { apart, useWords } from '../words';
import { covered, isNumber, less, more, put, read, uncover, wrongLine, type Value } from './json';
import { mark } from '../mark';

interface File {
    text: string;
    sum: string;
    covered: number;
}

/** The settings file of a plugin, as a form or as it is. Only what somebody changes is written, letter by letter. */
export function Config({ name, onSaved, onClose }: { name: string; onSaved: () => void; onClose: () => void }) {
    const { t } = useWords();
    const api = useApi();
    // The panel only knows a footer that stands directly in its dialog, so the buttons come here from inside.
    const [foot, setFoot] = useState<HTMLElement | null>(null);
    const [state, setState] = useState({ dirty: false, busy: false });
    const file = useQuery({ queryKey: api.key('config', name), queryFn: () => api.get<File>(`/plugins/${name}/config`), gcTime: 0, staleTime: Infinity, refetchOnWindowFocus: false, retry: false });
    return (
        <Box open onClose={onClose} title={t('config.title', { name: apart(name) })} {...state}>
            {file.data ? <Edit key={file.data.sum} foot={foot} name={name} file={file.data} again={() => void file.refetch()} onSaved={onSaved} onState={setState} onClose={onClose} /> : <Pending error={file.error} again={() => void file.refetch()} />}
            <Dialog.Footer>
                <div ref={setFoot} className='rustt-foot' />
            </Dialog.Footer>
        </Box>
    );
}

function Edit({ foot, name, file, again, onSaved, onState, onClose }: { foot: HTMLElement | null; name: string; file: File; again: () => void; onSaved: () => void; onState: (state: { dirty: boolean; busy: boolean }) => void; onClose: () => void }) {
    const { t } = useWords();
    const api = useApi();
    const console = useServerPermission('control.console');
    const [text, setText] = useState(file.text);
    const [base, setBase] = useState(file.text);
    const [raw, setRaw] = useState(() => read(file.text) === null);
    const [search, setSearch] = useState('');
    const [now, setNow] = useState(console);
    const whole = read(text);
    const save = useMutation({
        mutationFn: async () => {
            const { loading } = await api.put<{ loading: boolean }>(`/plugins/${name}/config`, { text, sum: file.sum, now });
            // Unloaded, written, loaded: a job does that. Closing the card does not stop it.
            for (let tries = 0; loading && tries < 40; tries++) {
                await new Promise((done) => setTimeout(done, 1500));
                const { state } = await api.get<{ state: string | null }>(`/plugins/${name}/saving`).catch(() => ({ state: 'working' }));
                if (state === 'done') return 'saved_loaded';
                if (state === 'failed') return 'unfinished';
            }
            return loading ? 'unfinished' : 'saved';
        },
        onSuccess: (done) => {
            (done === 'unfinished' ? toast.error : toast.success)(t(`config.${done}`));
            onSaved();
            onClose();
        },
    });
    const dirty = text !== base;
    useEffect(() => onState({ dirty, busy: save.isPending }), [onState, dirty, save.isPending]);
    const show = useMutation({
        mutationFn: () => api.post<{ words: string[] }>(`/plugins/${name}/config/show`, { sum: file.sum }),
        onSuccess: ({ words }) => {
            setBase(uncover(base, words));
            setText((before) => uncover(before, words));
        },
    });
    const line = whole ? null : wrongLine(text);
    return (
        <>
            <div ref={mark} className='rustt-form'>
                <div className='rustt-bar'>
                    <div role='group' aria-label={t('config.view')} className='rustt-picks'>
                        <button type='button' aria-pressed={!raw} disabled={!whole} onClick={() => setRaw(false)}>
                            {t('config.form')}
                        </button>
                        <button type='button' aria-pressed={raw} onClick={() => setRaw(true)}>
                            {t('config.text')}
                        </button>
                    </div>
                    {!raw && <Input type='search' aria-label={t('look_for')} placeholder={t('look_for')} value={search} onChange={(event) => setSearch(event.target.value)} />}
                </div>
                {file.covered > 0 && !show.isSuccess && (
                    <div className='rustt-bar'>
                        <p className='rustt-quiet'>
                            {t('config.hidden')} {t('config.show_about')}
                        </p>
                        <Button size='small' isSecondary color='grey' isLoading={show.isPending} onClick={() => show.mutate()}>
                            {t('config.show')}
                        </Button>
                    </div>
                )}
                <Wrong error={show.error} />
                {raw || !whole ? (
                    <TextArea className='rustt-code' dir='ltr' rows={18} spellCheck={false} aria-label={t('config.text')} aria-invalid={!whole} value={text} onChange={(event) => setText(event.target.value)} />
                ) : (
                    <div className='rustt-json'>
                        <Inside value={whole} text={text} words={search.trim().toLowerCase()} onChange={setText} />
                    </div>
                )}
                {!whole && (
                    <p role='alert' className='rustt-wrong'>
                        {line ? t('config.wrong_line', { line }) : t('config.wrong')}
                    </p>
                )}
                {console && <Switch checked={now} onChange={setNow} label={t('config.now')} description={t('config.now_about')} controlPosition='end' />}
                {save.isPending && now && (
                    <p className='rustt-quiet' aria-live='polite'>
                        {t('config.finishing')}
                    </p>
                )}
                <Wrong error={save.error} />
                {save.error && (
                    <Button.Text className='rustt-text' size='small' onClick={again}>
                        {t('config.again')}
                    </Button.Text>
                )}
            </div>
            {foot &&
                createPortal(
                    <>
                        <Shut busy={save.isPending} />
                        <Button isLoading={save.isPending} disabled={!whole || text === base} onClick={() => save.mutate()}>
                            {t('save')}
                        </Button>
                    </>,
                    foot,
                )}
        </>
    );
}

const matches = (name: string, value: Value, words: string): boolean => name.toLowerCase().includes(words) || value.said.toLowerCase().includes(words) || value.inside.some((one) => matches(one.name, one.value, words));

function Inside({ value, text, words, onChange }: { value: Value; text: string; words: string; onChange: (text: string) => void }) {
    const { t } = useWords();
    const list = value.kind === 'list';
    if (value.kind !== 'list' && value.kind !== 'group') return <One name='' value={value} text={text} words='' onChange={onChange} />;
    const shown = value.inside.map((one, n) => ({ ...one, n })).filter((one) => !words || matches(one.name, one.value, words));
    return (
        <div className='rustt-inside'>
            {shown.map((one) => (
                <div key={one.n} className='rustt-inside-row'>
                    <One name={list ? t('config.entry', { number: one.name }) : one.name} value={one.value} text={text} words={words && !one.name.toLowerCase().includes(words) ? words : ''} onChange={onChange} />
                    {list && !words && (
                        <Plain label={t('config.less', { number: one.name })} onClick={() => onChange(less(text, value, one.n))}>
                            <Minus aria-hidden />
                        </Plain>
                    )}
                </div>
            ))}
            {value.inside.length === 0 && <p className='rustt-quiet'>{t('config.empty')}</p>}
            {words && shown.length === 0 && <p className='rustt-quiet'>{t('nothing_found')}</p>}
            {list && !words && (
                <Button.Text className='rustt-text' size='small' onClick={() => onChange(more(text, value))}>
                    <Plus aria-hidden />
                    {t('config.more')}
                </Button.Text>
            )}
        </div>
    );
}

function One({ name, value, text, words, onChange }: { name: string; value: Value; text: string; words: string; onChange: (text: string) => void }) {
    const { t } = useWords();
    const id = useId();
    const [typed, setTyped] = useState<string | null>(null);
    // Emptied again, the hidden word stays.
    const [cover] = useState(covered(value.said) ? value.said : null);
    if (value.kind === 'list' || value.kind === 'group') {
        // Opened by hand it stays as it is; a search opens what it found.
        return (
            <details className='rustt-more' open={words ? true : undefined}>
                <summary>
                    <bdi>{name}</bdi>
                    <span className='rustt-quiet'>{t('config.count', { count: value.inside.length })}</span>
                </summary>
                <Inside value={value} text={text} words={words} onChange={onChange} />
            </details>
        );
    }
    if (value.kind === 'switch') return <Switch checked={value.said === 'true'} onChange={(on) => onChange(put(text, value, String(on)))} label={name} controlPosition='end' />;
    const shown = typed ?? value.said;
    const wrong = value.kind === 'number' && !isNumber(shown);
    return (
        <div className='rustt-field'>
            <label htmlFor={id}>
                <bdi>{name}</bdi>
            </label>
            {value.kind === 'nothing' ? (
                <Input id={id} disabled value='null' dir='ltr' />
            ) : value.kind === 'number' ? (
                <Input
                    id={id}
                    dir='ltr'
                    inputMode='decimal'
                    aria-invalid={wrong}
                    value={shown}
                    onChange={(event) => {
                        const said = event.target.value.trim();
                        // Half a number is not written into the file, only shown.
                        setTyped(isNumber(said) ? null : said);
                        if (isNumber(said)) onChange(put(text, value, said));
                    }}
                    onBlur={() => setTyped(null)}
                />
            ) : cover && (value.said === cover || value.said === '') ? (
                <Input id={id} dir='auto' autoComplete='off' placeholder={t('config.is_set')} value='' onChange={(event) => onChange(put(text, value, JSON.stringify(event.target.value)))} />
            ) : value.said.length > 80 || value.said.includes('\n') ? (
                <TextArea id={id} rows={3} dir='auto' value={value.said} onChange={(event) => onChange(put(text, value, JSON.stringify(event.target.value)))} />
            ) : (
                <Input id={id} dir='auto' value={value.said} onChange={(event) => onChange(put(text, value, JSON.stringify(event.target.value || cover || '')))} />
            )}
            {wrong && <p className='rustt-wrong'>{t('config.number')}</p>}
        </div>
    );
}
