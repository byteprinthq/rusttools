import { Alert, Button, Card, Input, Select, Switch, TextArea, toast, useServerPermission, useNavigationBlocker } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { stopOf, useApi, type Say, type Setting, type Settings as Data } from './api';
import { Field, Pending, toWrong, Wrong } from './ui';
import { apart, number, useWords, weekday } from './words';
import { zones } from './zones';
import { sure } from './address';

const word = (key: string) => key.replace('.', '_');

export function Settings() {
    const { t } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const [changed, setChanged] = useState<Record<string, string | null>>({});
    const [search, setSearch] = useState('');
    const [names, setNames] = useState(false);
    const creates = useServerPermission('file.create');
    const updates = useServerPermission('file.update');
    const start = useServerPermission('startup.update');
    const console = useServerPermission('control.console');
    const list = useQuery({ queryKey: api.key('settings'), queryFn: () => api.get<Data>('/settings') });
    const save = useMutation({
        mutationFn: () => api.put<Data>('/settings', { values: changed }),
        onSuccess: (data) => {
            queries.setQueryData(api.key('settings'), data);
            setChanged({});
            toast.success(t(data.state === 'offline' ? 'settings.saved_off' : 'settings.saved'));
        },
    });
    const reload = useMutation({ mutationFn: () => api.post('/settings/reload'), onSuccess: () => toast.success(t('settings.reloaded')) });
    useNavigationBlocker(Object.keys(changed).length > 0, { confirm: sure(t('leave_page')) });
    if (!list.data) return <Pending error={list.error} again={() => void list.refetch()} />;
    const { settings, tags, path, state } = list.data;
    const mayWrite = creates && updates;
    const words = search.trim().toLowerCase();
    const found = settings.filter((one) => !words || `${one.key} ${t(`set.${word(one.key)}`)} ${t(`set.${word(one.key)}_about`)}`.toLowerCase().includes(words));
    const groups = [...new Set(found.map((one) => one.group))];
    const count = Object.keys(changed).length;
    // What the panel refuses names the setting, so the sentence stands there.
    const about = (save.error as { response?: { data?: { about?: { name?: string } } } } | null)?.response?.data?.about?.name;
    const refused = ['value', 'variable'].includes(stopOf(save.error) ?? '') ? about : undefined;
    const wrong = (one: Setting): string | null => {
        const value = changed[one.key];
        if (value === undefined || value === null) return null;
        return faultOf(t, one, value) ?? (refused === one.key ? t('settings.value_wrong') : null);
    };
    const store = () => {
        const bad = settings.filter((one) => wrong(one) && refused !== one.key);
        if (!bad.length) return save.mutate();
        // It may be hidden by the search.
        setSearch('');
        toWrong();
    };
    const change = (setting: Setting, value: string | null) => {
        // The panel refused the value before this one.
        if (refused === setting.key) save.reset();
        setChanged(({ [setting.key]: _, ...rest }) => (value === (setting.from === 'game' && value === null ? null : setting.value) || (value === null && setting.from === 'game') ? rest : { ...rest, [setting.key]: value }));
    };

    return (
        <div className='rustt-stack'>
            <div className='rustt-bar'>
                <p className='rustt-quiet'>{t('settings.about', { file: apart(path) })}</p>
                {console && state === 'running' && (
                    <Button isSecondary color='grey' isLoading={reload.isPending} onClick={() => reload.mutate()}>
                        {t('settings.reload')}
                    </Button>
                )}
            </div>
            <Wrong error={reload.error} />
            {!mayWrite && <Alert type='info'>{t('settings.read_only')}</Alert>}
            <div className='rustt-bar'>
                <Input type='search' aria-label={t('look_for')} placeholder={t('look_for')} value={search} onChange={(event) => setSearch(event.target.value)} />
                <div className='rustt-picks'>
                    <button type='button' aria-pressed={names} title={t('settings.details_about')} onClick={() => setNames(!names)}>
                        {t('settings.details')}
                    </button>
                </div>
            </div>
            {found.length === 0 && <p className='rustt-none'>{t('nothing_found')}</p>}
            {groups.map((group) => (
                <Card key={group} className='rustt-group' title={t(`groups.${group}`)}>
                    <p className='rustt-quiet'>{t(`groups.${group}_about`)}</p>
                    <div className='rustt-settings'>
                        {found
                            .filter((one) => one.group === group)
                            .map((one) => (
                                <One key={one.key} setting={one} named={names} wrong={wrong(one)} tags={tags} value={one.key in changed ? (changed[one.key] ?? one.default) : one.value} off={!mayWrite || one.fixed || (one.from === 'start' && !start)} dirty={one.key in changed} onChange={(value) => change(one, value)} />
                            ))}
                    </div>
                </Card>
            ))}
            {count > 0 && (
                <div className='rustt-save'>
                    <span aria-live='polite'>{t('settings.changed', { count })}</span>
                    <Button isSecondary color='grey' disabled={save.isPending} onClick={() => setChanged({})}>
                        {t('settings.undo')}
                    </Button>
                    <Button isLoading={save.isPending} onClick={store}>
                        {t('save')}
                    </Button>
                    {!settings.some((one) => refused === one.key) && <Wrong error={save.error} />}
                </div>
            )}
        </div>
    );
}

/** The same limits as on the server, said before anything is sent. */
function faultOf(t: Say, { kind, least, most }: Setting, value: string): string | null {
    const limits = { least: least ?? 0, most: most ?? 0 };
    const within = value !== '' && Number(value) >= limits.least && Number(value) <= limits.most;
    if (kind === 'number') return /^\d+$/.test(value) && within ? null : t('settings.number_wrong', limits);
    if (kind === 'decimal') return /^\d+(\.\d+)?$/.test(value) && within ? null : t('settings.decimal_wrong', limits);
    if (kind === 'link') return value === '' || /^https:\/\/[^\s/.]+\.[^\s]+$/.test(value) ? null : t('settings.link_wrong');
    return kind === 'text' && value.trim().length < limits.least ? t('settings.text_wrong') : null;
}

function One({ setting, named, wrong, value, tags, off, dirty, onChange }: { setting: Setting; named: boolean; wrong: string | null; value: string; tags: string[][]; off: boolean; dirty: boolean; onChange: (value: string | null) => void }) {
    const { t, locale } = useWords();
    const name = t(`set.${word(setting.key)}`);
    const show = (value: string) =>
        setting.kind === 'switch' ? t(value === 'true' ? 'on' : 'off') : setting.kind === 'choice' ? choice(value) : value === '' ? t('settings.empty') : setting.kind === 'number' ? number(Number(value), locale) : apart(value.replace(/\.$/, ''));
    const choice = (value: string) => (setting.key === 'wipetimer.wipedayofweek' ? weekday(Number(value), locale) : value === '' ? t('settings.mode_normal') : t(`settings.mode_${value}`));
    const help = (
        <>
            {t(`set.${word(setting.key)}_about`)}{' '}
            <span className='rustt-default'>
                {t('settings.default', { value: show(setting.default) })}
                {setting.fixed ? ` ${t('settings.fixed')}` : ''}
            </span>{' '}
            {!off && value !== setting.default && (
                <button type='button' className='rustt-link' onClick={() => onChange(null)}>
                    {t('settings.back')}
                </button>
            )}
        </>
    );
    return (
        <div className='rustt-setting' data-dirty={dirty || undefined}>
            {setting.kind === 'switch' ? (
                <div className='rustt-field'>
                    <Switch checked={value === 'true'} disabled={off} onChange={(on) => onChange(String(on))} label={name} controlPosition='end' />
                    <p className='rustt-quiet'>{help}</p>
                </div>
            ) : setting.kind === 'tags' ? (
                <div className='rustt-field'>
                    <span className='rustt-label'>{name}</span>
                    <Tags value={value} tags={tags} off={off} onChange={onChange} />
                    <p className='rustt-quiet'>{help}</p>
                </div>
            ) : (
                <Field label={name} help={help} wrong={wrong}>
                    {(id, about) =>
                        setting.kind === 'choice' ? (
                            <Select id={id} disabled={off} value={value} onChange={(next) => onChange(String(next))} options={setting.choices!.map((one) => ({ value: one, label: choice(one) }))} />
                        ) : setting.kind === 'zone' ? (
                            <Select id={id} disabled={off} value={value} onChange={(next) => onChange(String(next))} options={zones(value).map((one) => ({ value: one, label: one }))} />
                        ) : setting.kind === 'long' ? (
                            <TextArea id={id} aria-describedby={about} disabled={off} rows={4} maxLength={setting.most ?? undefined} value={value.replaceAll('\\n', '\n')} onChange={(event) => onChange(event.target.value.replaceAll('"', "'").replaceAll('\\', '/').replaceAll('\n', '\\n'))} />
                        ) : (
                            <Input
                                id={id}
                                aria-describedby={about}
                                disabled={off}
                                dir={setting.kind === 'text' ? undefined : 'ltr'}
                                className={setting.kind === 'number' || setting.kind === 'decimal' ? 'rustt-short' : undefined}
                                type={setting.kind === 'link' ? 'url' : setting.kind === 'text' ? 'text' : 'number'}
                                step={setting.kind === 'decimal' ? 'any' : undefined}
                                min={setting.least ?? undefined}
                                max={setting.kind === 'text' || setting.kind === 'link' ? undefined : (setting.most ?? undefined)}
                                maxLength={setting.kind === 'text' || setting.kind === 'link' ? (setting.most ?? undefined) : undefined}
                                value={value}
                                onChange={(event) => onChange(event.target.value.replaceAll('"', "'"))}
                            />
                        )
                    }
                </Field>
            )}
            {named && (
                <code dir='ltr' className='rustt-key'>
                    {setting.key}
                </code>
            )}
        </div>
    );
}

/** Tags of one row rule each other out, and the server list shows four at most. */
function Tags({ value, tags, off, onChange }: { value: string; tags: string[][]; off: boolean; onChange: (value: string) => void }) {
    const { t } = useWords();
    const on = value.split(',').filter(Boolean);
    const press = (tag: string) => {
        const row = tags.find((row) => row.includes(tag))!;
        onChange((on.includes(tag) ? on.filter((one) => one !== tag) : [...on.filter((one) => !row.includes(one)), tag]).join(','));
    };
    return (
        <div role='group' aria-label={t('set.server_tags')} className='rustt-picks' dir='ltr'>
            {tags.flat().map((tag) => (
                <button key={tag} type='button' aria-pressed={on.includes(tag)} disabled={off || (!on.includes(tag) && on.length >= 4 && !tags.find((row) => row.includes(tag))!.some((one) => on.includes(one)))} onClick={() => press(tag)}>
                    {tag}
                </button>
            ))}
        </div>
    );
}
