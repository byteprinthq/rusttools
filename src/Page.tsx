import { http, PageHeading, ServerContentBlock, Spinner, useCurrentServerRequired, useServerPermission } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useEffect, useState, type ComponentType } from 'react';
import { People } from './People';
import { Plugins } from './plugins/Plugins';
import { Quick } from './Quick';
import { Rights } from './plugins/Rights';
import { Settings } from './Settings';
import { useWords } from './words';
import { Wipes } from './wipes/Wipes';

const parts: Record<string, ComponentType> = { wipes: Wipes, plugins: Plugins, rights: Rights, settings: Settings, people: People };

const asked = () => new URLSearchParams(location.hash.slice(1)).get('part') ?? '';

export default function Page() {
    const { t } = useWords();
    const permissions = useServerPermission('ext.rusttools.permissions');
    const settings = useServerPermission('ext.rusttools.settings');
    const people = useServerPermission('ext.rusttools.people');
    const quick = useServerPermission('ext.rusttools.quick');
    const console = useServerPermission('control.console');
    const files = useServerPermission('file.read');
    const reads = useServerPermission('file.read-content');
    // What Plans closed is not shown. The same question the menu asked, so it is there already.
    const { uuid } = useCurrentServerRequired().attributes;
    const here = useQuery({ queryKey: ['rusttools', uuid, 'here'], queryFn: async () => (await http.get<{ fits: boolean; plugins: boolean }>(`/api/client/servers/${uuid}/extensions/rusttools/here`)).data, staleTime: 300_000, retry: false });
    // The tabs a person's rights give are there from the start, so nothing jumps when Plans' answer comes. Until then, and when Plans
    // says no, the two about plugins cannot be chosen.
    const tabs = ['wipes', files && 'plugins', permissions && console && 'rights', settings && files && reads && 'settings', people && files && reads && 'people'].filter((one) => typeof one === 'string');
    const modded = (one: string) => one === 'plugins' || one === 'rights';
    const open = tabs.filter((one) => !modded(one) || here.data?.plugins === true);
    const [chosen, setChosen] = useState(asked);
    const waits = here.isPending && modded(chosen) && tabs.includes(chosen);
    const part = waits || open.includes(chosen) ? chosen : 'wipes';
    const Part = parts[part]!;
    const off = here.data?.plugins === false && tabs.some(modded);
    // On a phone the tabs scroll sideways.
    useEffect(() => {
        document.getElementById(`rustt-tab-${part}`)?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    }, [part]);
    const go = (to: string) => {
        setChosen(to);
        // So that a reload or a link leads to the same part.
        history.replaceState(history.state, '', `#part=${to}`);
    };

    return (
        <ServerContentBlock title={t('title')}>
            <PageHeading title={t('title')} description={t('about')} />
            <div className='rustt-page'>
                {quick && console && <Quick />}
                <div role='tablist' aria-label={t('title')} className='rustt-tabs'>
                    {tabs.map((one) => (
                        <button
                            key={one}
                            type='button'
                            role='tab'
                            id={`rustt-tab-${one}`}
                            aria-selected={part === one}
                            aria-controls='rustt-part'
                            disabled={!open.includes(one)}
                            aria-describedby={off && modded(one) ? 'rustt-mods-off' : undefined}
                            tabIndex={part === one ? 0 : -1}
                            className='rustt-tab'
                            onClick={() => go(one)}
                            onKeyDown={(event) => {
                                const right = getComputedStyle(event.currentTarget).direction === 'rtl' ? -1 : 1;
                                const step = event.key === 'ArrowRight' ? right : event.key === 'ArrowLeft' ? -right : 0;
                                if (!step) return;
                                const next = open[(Math.max(0, open.indexOf(one)) + step + open.length) % open.length]!;
                                go(next);
                                document.getElementById(`rustt-tab-${next}`)?.focus();
                            }}
                        >
                            {t(`tabs.${one}`)}
                        </button>
                    ))}
                </div>
                {off && (
                    <p id='rustt-mods-off' className='rustt-mods-off rustt-quiet'>
                        {t('mods_closed')}
                    </p>
                )}
                <div role='tabpanel' id='rustt-part' aria-labelledby={`rustt-tab-${part}`} key={part} className='rustt-part'>
                    {waits ? <Spinner size='large' centered /> : <Part />}
                </div>
            </div>
        </ServerContentBlock>
    );
}
