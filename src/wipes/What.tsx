import { Alert, bytesToString, Checkbox } from '@pterodactyl/sdk';
import { useId, type ReactNode } from 'react';
import type { FileThere, Look, WipeKind } from '../api';
import { Choice } from '../ui';
import { apart, useWords } from '../words';

const other = (list: string[], name: string, on: boolean) => (on ? [...list, name] : list.filter((one) => one !== name));

/** What goes: found on this server and shown by name, never assumed. */
export function What({ look, kind, kinds, others, data, onKind, onChange }: { look: Look; kind: WipeKind; kinds: string[]; others: string[]; data: string[]; onKind: (kind: WipeKind) => void; onChange: (some: { kinds?: string[]; others?: string[]; data?: string[] }) => void }) {
    const { t } = useWords();
    const none = look.kinds.every((one) => one.files.length === 0);
    // A ticked name that is not there any more can still be taken out.
    const gone = data.filter((name) => !look.data?.files.some((file) => file.name === name));
    return (
        <>
            <Choice named label={t('form.what')} value={kind} onChange={onKind} options={(['map', 'both', 'all'] as const).map((one) => ({ value: one, label: t(`kinds.${one}`), about: t(`kinds.${one}_about`) }))} />
            {none && <Alert type='info'>{t('what.none', { folder: apart(look.folder) })}</Alert>}
            <fieldset className='rustt-ticks'>
                <legend>{t('what.files', { folder: apart(look.folder) })}</legend>
                {look.kinds.map((one) => (
                    <Tick key={one.kind} on={kinds.includes(one.kind)} onChange={(on) => onChange({ kinds: other(kinds, one.kind, on) })} name={t(`files.${one.kind}`)} files={one.files}>
                        {t(`files.${one.kind}_about`)} {one.disputed && kind !== 'all' && t('what.disputed')}
                    </Tick>
                ))}
            </fieldset>
            {look.others.length > 0 && (
                <fieldset className='rustt-ticks'>
                    <legend>{t('what.others')}</legend>
                    <p className='rustt-quiet'>{t('what.others_about')}</p>
                    <div className='rustt-long'>
                        {look.others.map((one) => (
                            <Tick key={one.name} on={others.includes(one.name)} onChange={(on) => onChange({ others: other(others, one.name, on) })} name={one.name} size={one.size} />
                        ))}
                    </div>
                </fieldset>
            )}
            {(look.data?.files.length || gone.length) > 0 && (
                <details className='rustt-more' open={data.length > 0}>
                    <summary>{t('what.data_open')}</summary>
                    <p className='rustt-quiet'>{t('what.data_about', { folder: apart(look.data?.folder ?? '') })}</p>
                    <fieldset className='rustt-ticks rustt-long'>
                        <legend className='rustt-hidden'>{t('what.data')}</legend>
                        {look.data?.files.map((one) => (
                            <Tick key={one.name} on={data.includes(one.name)} off={one.locked} onChange={(on) => onChange({ data: other(data, one.name, on) })} name={one.name} size={one.size}>
                                {one.locked ? t('what.locked') : one.size === null ? t('what.folder') : null}
                            </Tick>
                        ))}
                        {gone.map((name) => (
                            <Tick key={name} on onChange={() => onChange({ data: other(data, name, false) })} name={name} />
                        ))}
                    </fieldset>
                </details>
            )}
            <p className='rustt-quiet'>{t('what.stays', { names: apart(['cfg', 'companion.id', ...look.stays.filter((name) => name !== 'cfg' && name !== 'companion.id')].join(', ')) })}</p>
        </>
    );
}

function Tick({ on, off, onChange, name, size, files, children }: { on: boolean; off?: boolean; onChange: (on: boolean) => void; name: string; size?: number | null; files?: FileThere[]; children?: ReactNode }) {
    const { t } = useWords();
    const id = useId();
    const all = files?.reduce((sum, one) => sum + one.size, 0) ?? size;
    return (
        <div className='rustt-tick' data-on={on || undefined}>
            <Checkbox id={id} checked={on} disabled={off} onChange={onChange} />
            <div>
                <label htmlFor={id}>
                    <bdi>{name}</bdi>
                    <span className='rustt-quiet rustt-number'>{files ? (files.length ? t('what.found', { count: files.length, size: bytesToString(all ?? 0) }) : t('what.not_found')) : all != null ? bytesToString(all) : ''}</span>
                </label>
                {children && <p className='rustt-quiet'>{children}</p>}
                {files && files.length > 0 && (
                    <details className='rustt-more'>
                        <summary>{t('what.names')}</summary>
                        <ul className='rustt-files'>
                            {files.map((one) => (
                                <li key={one.name}>
                                    <bdi>{one.name}</bdi>
                                    <span>{bytesToString(one.size)}</span>
                                </li>
                            ))}
                        </ul>
                    </details>
                )}
            </div>
        </div>
    );
}
