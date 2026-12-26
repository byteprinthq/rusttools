import { Alert, Button, bytesToString, Dialog, Input, Select, Switch, TextArea, useServerPermission } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useRef, useState } from 'react';
import { refusedFields, stopOf, useApi, type Look, type MapWish, type Plan, type Rule, type Wants, type WipeKind } from '../api';
import { mark } from '../mark';
import { Box, Choice, Fact, Field, Pending, Picks, Shut, toWrong, Wrong } from '../ui';
import { apart, exactly, useWords, weekday } from '../words';
import { here, zones } from '../zones';
import { useRule } from './rule';
import { What } from './What';

type Step = 'when' | 'what' | 'map' | 'around' | 'check';
/** What can be wrong, and on which step its field stands. The names are those of the server, so that its refusals find their field too. */
const places = {
    'rule.first': 'when', 'rule.time': 'when', 'rule.zone': 'when', 'rule.after': 'when',
    kinds: 'what', patterns: 'what',
    'map.seed': 'map', 'map.size': 'map', 'map.seeds': 'map', 'map.url': 'map',
    text: 'around', free: 'around', commands: 'around',
} as const satisfies Record<string, Step>;
type Place = keyof typeof places;
type Wrongs = Partial<Record<Place, string>>;
type Wish = Omit<Wants, 'map'> & { kind: WipeKind; rule: Rule; map: MapWish };

const minutes = [60, 30, 10, 5, 1];
const seedOf = (text: string) => (/^\d{1,10}$/.test(text.trim()) && Number(text) <= 2147483647 ? Number(text) : null);
const sizeOf = (text: string) => (/^\d{4}$/.test(text.trim()) && Number(text) >= 1000 && Number(text) <= 6000 ? Number(text) : null);

const afterOf = (text: string) => /^\d{1,4}$/.test(text.trim()) && Number(text) <= 1440;

/** "1234 3500" in each line: a seed and, if wanted, a size. Null when a line is something else. */
function seedsOf(text: string): MapWish['seeds'] | null {
    const rows = text
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean)
        .map((line) => line.split(/[\s,;]+/));
    const seeds = rows.map(([seed, size]) => ({ seed: seedOf(seed!), size: size ? sizeOf(size) : null, wrong: !!size && sizeOf(size) === null }));
    if (!seeds.length || seeds.length > 200 || seeds.some((one) => one.seed === null || one.wrong)) return null;
    return seeds.map(({ seed, size }) => ({ seed: seed!, size }));
}

const linesOf = (text: string) => text.split('\n').map((line) => line.trim()).filter(Boolean);
/** The rules of the server, so that a line that cannot be right is said here. */
const patternsRight = (lines: string[]) => lines.length <= 20 && new Set(lines).size === lines.length && lines.every((one) => one.length <= 120 && /^(data\/)?[^/\\]+$/.test(one) && /[^*?.\s]/.test(one));
/** Which of these names a pattern means: * is anything, ? one character. */
export const fits = (patterns: string[], name: string) => patterns.some((one) => new RegExp(`^${one.replace(/[.+^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '.*').replace(/\?/g, '.')}$`, 'i').test(name));

const today = () => {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
};

/** One card, step by step: for a wipe now and for a plan alike. Nothing happens before the last step, which says everything. */
export function Form({ kind, plan, onClose }: { kind: 'now' | 'plan'; plan?: Plan; onClose: () => void }) {
    const { t } = useWords();
    const api = useApi();
    const look = useQuery({ queryKey: api.key('look'), queryFn: () => api.get<Look>('/wipes/look'), gcTime: 0, staleTime: 0, refetchOnWindowFocus: false });
    const title = t(kind === 'now' ? 'form.now' : plan ? 'form.edit' : 'form.plan');
    // What was looked up while the card opens stays, even when it is asked again.
    return look.data && !look.isFetching ? (
        <Steps title={title} kind={kind} plan={plan} look={look.data} again={() => void look.refetch()} onClose={onClose} />
    ) : (
        <Box open onClose={onClose} title={title}>
            <Pending error={look.isFetching ? null : look.error} again={() => void look.refetch()} />
        </Box>
    );
}

function Steps({ title, kind, plan, look, again, onClose }: { title: string; kind: 'now' | 'plan'; plan?: Plan; look: Look; again: () => void; onClose: () => void }) {
    const { t, locale } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const deletes = useServerPermission('backup.delete');
    const none = kind === 'now' && look.backup === 'full' && look.backups.length === 0;
    const steps: Step[] = kind === 'now' ? ['what', 'map', 'around', 'check'] : ['when', 'what', 'map', 'around', 'check'];
    const [step, setStep] = useState<Step>(steps[0]!);
    const chosen = (what: WipeKind) => look.kinds.filter((one) => one.for.includes(what)).map((one) => one.kind);
    const says = !look.rights.includes('control.console') && (kind === 'plan' || look.state === 'running');
    const changesMap = !look.rights.includes('startup.update') && !look.map.fixed;
    const [wish, setWish] = useState<Wish>(() =>
        plan
            ? { ...plan.wants, kind: plan.kind, rule: plan.rule }
            : {
                  kind: 'map',
                  rule: { type: 'forced', after: 0 },
                  kinds: chosen('map'),
                  others: [],
                  data: [],
                  map: { mode: changesMap ? 'new' : 'keep' },
                  minutes: says && kind === 'plan' ? minutes : [],
                  text: t('form.text_first'),
                  backup: look.backup === 'free',
                  full: 'stop',
                  free: null,
                  seen: [],
                  start: !look.rights.includes('control.start'),
              },
    );
    const [seed, setSeed] = useState(String(wish.map.seed ?? ''));
    const [size, setSize] = useState(String(wish.map.size ?? ''));
    const [after, setAfter] = useState(String(wish.rule.after ?? 0));
    const [patterns, setPatterns] = useState((wish.patterns ?? []).join('\n'));
    const [commands, setCommands] = useState((wish.commands ?? []).join('\n'));
    const [seeds, setSeeds] = useState((wish.map.seeds ?? []).map((one) => [one.seed, one.size].filter(Boolean).join(' ')).join('\n'));
    const set = (some: Partial<Wish>) => setWish((before) => ({ ...before, ...some }));

    const names = look.kinds.filter((one) => wish.kinds.includes(one.kind)).flatMap((one) => one.files);
    const more = { patterns: linesOf(patterns), commands: linesOf(commands) };
    const found = patternsRight(more.patterns) ? look.others.filter((one) => fits(more.patterns, one.name) && !wish.others.includes(one.name)) : [];
    const foundData = patternsRight(more.patterns) ? (look.data?.files ?? []).filter((one) => !one.locked && !wish.data.includes(one.name) && fits(more.patterns, `data/${one.name}`)).map((one) => ({ name: `data/${one.name}`, size: one.size ?? 0 })) : [];
    const files = [...names, ...look.others.filter((one) => wish.others.includes(one.name)), ...found, ...foundData];
    const map: MapWish = {
        mode: wish.map.mode,
        ...(wish.map.mode === 'this' ? { seed: seedOf(seed) ?? undefined } : {}),
        ...(wish.map.mode === 'list' ? { seeds: seedsOf(seeds) ?? undefined, order: wish.map.order ?? 'turn' } : {}),
        ...(wish.map.mode === 'own' ? { url: wish.map.url?.trim() } : sizeOf(size) ? { size: sizeOf(size)! } : {}),
    };
    // Now one backup is chosen by name; for a plan its owner says beforehand what happens on a day without room.
    const choosing = kind === 'now' && wish.backup && look.backup === 'full';
    const all: Partial<Record<Place, string | false>> = {
        'rule.first': wish.rule.type === 'biweekly' && !(wish.rule.first && wish.rule.first > '2020-01-01' && wish.rule.first < '2100-01-01' && wish.rule.first.length === 10) && t('when.first_wrong'),
        'rule.time': wish.rule.type !== 'forced' && !wish.rule.time && t('when.time_wrong'),
        'rule.after': wish.rule.type === 'forced' && !afterOf(after) && t('when.after_wrong'),
        kinds: wish.kinds.length + wish.others.length + wish.data.length + more.patterns.length === 0 && t('what.wrong'),
        patterns: more.patterns.length > 0 && !patternsRight(more.patterns) && t('what.patterns_wrong'),
        commands: (more.commands.length > 5 || more.commands.some((one) => one.length > 200)) && t('form.commands_wrong'),
        'map.seed': map.mode === 'this' && map.seed === undefined && t('map.seed_wrong'),
        'map.size': map.mode !== 'own' && size.trim() !== '' && sizeOf(size) === null && t('map.size_wrong'),
        'map.seeds': map.mode === 'list' && !map.seeds && t('map.seeds_wrong'),
        'map.url': map.mode === 'own' && !/^https?:\/\/[^\s"'\\$`<>]+$/.test(map.url ?? '') && t('map.url_wrong'),
        text: wish.minutes.length > 0 && wish.text.trim() === '' && t('form.text_wrong'),
        free: choosing && wish.free === null && t('form.full_wrong'),
    };
    // Said when somebody wants to go on, or at once where something was typed that cannot be right.
    const [tried, setTried] = useState<Step[]>([]);
    const typed: Partial<Record<Place, boolean>> = { 'rule.first': !!wish.rule.first, 'rule.after': true, 'map.seed': seed.trim() !== '', 'map.size': true, 'map.seeds': seeds.trim() !== '', 'map.url': !!wish.map.url, patterns: patterns.trim() !== '', commands: true };
    const entered = JSON.stringify([wish, seed, size, seeds, after, patterns, commands]);
    const [first] = useState(entered);
    const [refused, setRefused] = useState<{ at: string; places: Place[] }>({ at: '', places: [] });
    const refusals: Record<Place, string> = {
        'rule.first': t('when.first_wrong'), 'rule.time': t('when.time_wrong'), 'rule.zone': t('when.zone_wrong'), 'rule.after': t('when.after_wrong'), kinds: t('what.wrong'),
        'map.seed': t('map.seed_wrong'), 'map.size': t('map.size_wrong'), 'map.seeds': t('map.seeds_wrong'), 'map.url': t('map.url_wrong'), text: t('form.text_wrong'), free: t('stops.backup_gone'), patterns: t('what.patterns_wrong'), commands: t('form.commands_wrong'),
    };
    // The fields that are on the page; a sentence at another one would not be seen.
    const there: Record<Place, boolean> = {
        'rule.first': wish.rule.type === 'biweekly', 'rule.time': wish.rule.type !== 'forced', 'rule.zone': wish.rule.type !== 'forced', 'rule.after': wish.rule.type === 'forced', kinds: true,
        'map.seed': map.mode === 'this', 'map.size': map.mode !== 'own', 'map.seeds': map.mode === 'list', 'map.url': map.mode === 'own', text: wish.minutes.length > 0, free: choosing, patterns: true, commands: says,
    };
    const wrong: Wrongs = {};
    for (const place of Object.keys(places) as Place[]) {
        const said = all[place];
        if (said && (tried.includes(places[place]) || typed[place])) wrong[place] = said;
        // What the panel refused stays until something is changed.
        else if (refused.at === entered && refused.places.includes(place)) wrong[place] = refusals[place];
    }
    const faulty = (at: Step) => (Object.keys(places) as Place[]).some((place) => places[place] === at && all[place]);
    const send = useMutation({
        mutationFn: async () => {
            const { rule: chosenRule, ...rest } = wish;
            const rule = chosenRule.type === 'forced' ? { ...chosenRule, after: Number(after) } : chosenRule;
            const body = { ...rest, ...more, map, seen: [...look.kinds.flatMap((one) => one.files), ...look.others].map((one) => one.name) };
            if (kind === 'now') return api.post('/wipes', { ...body, full: choosing ? 'named' : 'stop', free: choosing ? wish.free : null });
            return plan ? api.put(`/plans/${plan.id}`, { ...body, rule, on: plan.on || plan.note !== null }) : api.post('/plans', { ...body, rule, on: true });
        },
        onSuccess: () => {
            void queries.invalidateQueries({ queryKey: api.key('wipes') });
            onClose();
        },
        onMutate: () => setRefused({ at: '', places: [] }),
        onError: (error) => {
            const fields = stopOf(error) === 'backup_gone' ? ['free'] : refusedFields(error);
            const found = (Object.keys(places) as Place[]).filter((place) => there[place] && fields.some((field) => field === place || field.startsWith(`${place}.`) || (place === 'kinds' && /^(others|data)\b/.test(field)) || (place === 'text' && field.startsWith('minutes'))));
            if (!found.length) return;
            setRefused({ at: entered, places: found });
            setStep(places[found[0]!]);
            toWrong();
        },
    });
    const goOn = () => {
        const bad = steps.slice(0, place + 1).find(faulty);
        if (bad) {
            setTried([...tried, bad]);
            setStep(bad);
            toWrong();
        } else if (next) setStep(next);
        else send.mutate();
    };
    const place = steps.indexOf(step);
    const next = steps[place + 1];
    const top = useRef<HTMLHeadingElement>(null);
    useEffect(() => {
        if (place > 0) top.current?.focus();
    }, [place]);
    const blocked = look.rights.filter((right) => right === 'control.stop' || right.startsWith('file.'));

    return (
        <Box open onClose={onClose} title={title} dirty={entered !== first} busy={send.isPending}>
            <div ref={mark} className='rustt-form' key={step}>
                <div>
                    <p className='rustt-quiet'>{t('form.step', { step: place + 1, steps: steps.length })}</p>
                    <h3 ref={top} tabIndex={-1} className='rustt-step-name'>
                        {t(`form.${step}`)}
                    </h3>
                </div>
                {blocked.length > 0 ? (
                    <Alert type='warning'>{t('form.rights', { rights: blocked.join(', ') })}</Alert>
                ) : step === 'when' ? (
                    <When rule={wish.rule} after={after} wrong={wrong} onAfter={setAfter} onChange={(rule) => set({ rule })} />
                ) : step === 'what' ? (
                    <>
                        {wrong.kinds && (
                            <p role='alert' className='rustt-wrong'>
                                {wrong.kinds}
                            </p>
                        )}
                        <What look={look} kind={wish.kind} kinds={wish.kinds} others={wish.others} data={wish.data} onKind={(what) => set({ kind: what, kinds: chosen(what) })} onChange={set} />
                        <Field label={t('what.patterns')} help={t('what.patterns_about', { star: apart('*'), data: apart('data/') })} wrong={wrong.patterns}>
                            {(id, about) => <TextArea id={id} aria-describedby={about} dir='ltr' rows={3} value={patterns} placeholder={'Log.*.txt\ndata/Kits*.json'} onChange={(event) => setPatterns(event.target.value)} />}
                        </Field>
                        {found.length + foundData.length > 0 && <p className='rustt-quiet'>{t('what.patterns_found', { names: apart([...found, ...foundData].slice(0, 12).map((one) => one.name).join(', ')), count: found.length + foundData.length })}</p>}
                    </>
                ) : step === 'map' ? (
                    <>
                        <p className='rustt-quiet'>{look.map.url ? t('map.now_own') : t('map.now', { seed: look.map.seed ?? '?', size: look.map.size ?? '?' })}</p>
                        {!changesMap && <Alert type='info'>{t('map.fixed')}</Alert>}
                        <Choice
                            label={t('map.title')}
                            value={wish.map.mode}
                            onChange={(mode) => set({ map: { ...wish.map, mode } })}
                            options={(['new', 'this', ...(kind === 'plan' ? ['list' as const] : []), 'own', 'keep'] as MapWish['mode'][]).map((mode) => ({ value: mode, label: t(`map.${mode}`), about: t(`map.${mode}_about`), disabled: mode !== 'keep' && !changesMap }))}
                        />
                        {wish.map.mode === 'this' && (
                            <Field label={t('map.seed')} help={t('map.seed_help')} wrong={wrong['map.seed']}>
                                {(id, about) => <Input id={id} aria-describedby={about} className='rustt-short' dir='ltr' inputMode='numeric' value={seed} onChange={(event) => setSeed(event.target.value)} />}
                            </Field>
                        )}
                        {wish.map.mode === 'list' && (
                            <>
                                <Field label={t('map.seeds')} help={t('map.seeds_help')} wrong={wrong['map.seeds']}>
                                    {(id, about) => <TextArea id={id} aria-describedby={about} dir='ltr' rows={5} value={seeds} placeholder={'1337 4500\n2026'} onChange={(event) => setSeeds(event.target.value)} />}
                                </Field>
                                <Field label={t('map.order')}>
                                    {(id) => <Select id={id} value={wish.map.order ?? 'turn'} onChange={(order) => set({ map: { ...wish.map, order: order as 'turn' | 'chance' } })} options={(['turn', 'chance'] as const).map((one) => ({ value: one, label: t(`map.${one}`) }))} />}
                                </Field>
                            </>
                        )}
                        {wish.map.mode === 'own' ? (
                            <Field label={t('map.url')} help={t('map.url_help')} wrong={wrong['map.url']}>
                                {(id, about) => <Input id={id} aria-describedby={about} dir='ltr' type='url' placeholder='https://example.com/my.map' value={wish.map.url ?? ''} maxLength={500} onChange={(event) => set({ map: { ...wish.map, url: event.target.value } })} />}
                            </Field>
                        ) : (
                            changesMap && (
                                <Field label={t('map.size')} help={t('map.size_help')} wrong={wrong['map.size']}>
                                    {(id, about) => <Input id={id} aria-describedby={about} className='rustt-short' dir='ltr' inputMode='numeric' placeholder={look.map.size ?? ''} value={size} onChange={(event) => setSize(event.target.value)} />}
                                </Field>
                            )
                        )}
                    </>
                ) : step === 'around' ? (
                    <>
                        <div className='rustt-field'>
                            <span className='rustt-label'>{t('form.minutes')}</span>
                            {says ? <Picks label={t('form.minutes')} options={minutes.map((one) => ({ value: one, label: t('form.minute', { count: one }) }))} picked={wish.minutes} onChange={(picked) => set({ minutes: picked })} /> : <p className='rustt-quiet'>{t(look.rights.includes('control.console') ? 'form.minutes_right' : 'form.minutes_off')}</p>}
                            {says && <p className='rustt-quiet'>{t('form.minutes_about')}</p>}
                        </div>
                        {wish.minutes.length > 0 && (
                            <Field label={t('form.text')} help={t('form.text_help', { place: apart('{minutes}') })} wrong={wrong.text}>
                                {(id, about) => <Input id={id} aria-describedby={about} value={wish.text} maxLength={200} onChange={(event) => set({ text: event.target.value })} />}
                            </Field>
                        )}
                        <Switch checked={wish.backup} disabled={!wish.backup && (look.backup === 'off' || look.backup === 'right' || none)} onChange={(backup) => set({ backup })} label={t('form.backup')} description={t(none ? 'back.room' : look.backup === 'free' || (look.backup === 'full' && kind === 'plan') ? 'form.backup_about' : `form.backup_${look.backup}`)} controlPosition='end' />
                        {choosing && (
                            <Field label={t('form.full_which')} help={t('form.full_named_about')} wrong={wrong.free}>
                                {(id, about) => <Select id={id} aria-describedby={about} value={wish.free} placeholder={t('form.full_choose')} onChange={(free) => set({ free: String(free) })} options={look.backups.map((one) => ({ value: one.id, label: `${apart(one.name)} (${exactly(one.at, locale)}, ${bytesToString(one.size)})` }))} />}
                            </Field>
                        )}
                        {kind === 'plan' && wish.backup && (
                            <Choice label={t('form.room_then')} value={wish.full} onChange={(full) => set({ full })} options={(['stop', 'without', 'oldest'] as const).map((full) => ({ value: full, label: t(`form.full_${full}`), about: t(`form.full_${full}_about`), disabled: full === 'oldest' && !deletes }))} />
                        )}
                        {says && (
                            <Field label={t('form.commands')} help={t('form.commands_about')} wrong={wrong.commands}>
                                {(id, about) => <TextArea id={id} aria-describedby={about} dir='ltr' rows={2} value={commands} onChange={(event) => setCommands(event.target.value)} />}
                            </Field>
                        )}
                        <Switch checked={wish.start} disabled={look.rights.includes('control.start')} onChange={(start) => set({ start })} label={t('form.start')} description={t('form.start_about')} controlPosition='end' />
                    </>
                ) : (
                    <Check commands={more.commands} wish={wish} map={map} files={files} look={look} now={kind === 'now'} />
                )}
                {!refused.places.length && <Wrong error={send.error} />}
                {stopOf(send.error) === 'files' && (
                    <Button isSecondary onClick={again}>
                        {t('form.look_again')}
                    </Button>
                )}
            </div>
            <Dialog.Footer>
                {place > 0 ? (
                    <Button isSecondary color='grey' disabled={send.isPending} onClick={() => setStep(steps[place - 1]!)}>
                        {t('form.previous')}
                    </Button>
                ) : (
                    <Shut />
                )}
                {blocked.length === 0 && (
                    <Button color={!next && kind === 'now' ? 'red' : 'primary'} isLoading={send.isPending} onClick={goOn}>
                        {t(next ? 'form.next' : kind === 'now' ? 'now.go' : 'plans.save')}
                    </Button>
                )}
            </Dialog.Footer>
        </Box>
    );
}

function When({ rule, after, wrong, onAfter, onChange }: { rule: Rule; after: string; wrong: Wrongs; onAfter: (after: string) => void; onChange: (rule: Rule) => void }) {
    const { t, locale } = useWords();
    const day = { zone: rule.zone ?? here(), time: rule.time ?? '18:00' };
    const make = (type: Rule['type']): Rule =>
        type === 'forced' ? { type, after: 0 } : type === 'biweekly' ? { type, ...day, first: rule.first ?? today() } : type === 'monthly' ? { type, ...day, weekday: rule.weekday ?? 4, nth: rule.nth ?? 1 } : { type, ...day, weekday: rule.weekday ?? 4 };
    const api = useApi();
    const asked = rule.type === 'forced' ? { ...rule, after: Number(after) } : rule;
    const complete = rule.type === 'forced' ? afterOf(after) : !!rule.time && (rule.type !== 'biweekly' || !wrong['rule.first']);
    const dates = useQuery({ queryKey: api.key('dates', JSON.stringify(asked)), queryFn: () => api.post<{ dates: string[] }>('/plans/preview', { rule: asked }), enabled: complete, placeholderData: (before) => before, staleTime: 60_000 });
    return (
        <>
            <Choice named label={t('form.when')} value={rule.type} onChange={(type) => onChange(make(type))} options={(['forced', 'weekly', 'biweekly', 'monthly'] as const).map((type) => ({ value: type, label: t(`when.${type}`), about: t(`when.${type}_about`) }))} />
            {rule.type === 'forced' ? (
                <Field label={t('when.after')} help={t('when.after_help')} wrong={wrong['rule.after']}>
                    {(id, about) => <Input id={id} aria-describedby={about} className='rustt-short' dir='ltr' inputMode='numeric' maxLength={6} value={after} onChange={(event) => onAfter(event.target.value)} />}
                </Field>
            ) : (
                <div className='rustt-fields'>
                    {rule.type === 'biweekly' && <Field label={t('when.first')} wrong={wrong['rule.first']}>{(id, about) => <Input id={id} aria-describedby={about} type='date' min='2020-01-02' max='2099-12-31' value={rule.first ?? ''} onChange={(event) => onChange({ ...rule, first: event.target.value })} />}</Field>}
                    {rule.type === 'monthly' && (
                        <Field label={t('when.nth')}>{(id) => <Select id={id} value={rule.nth ?? 1} onChange={(nth) => onChange({ ...rule, nth: Number(nth) })} options={[1, 2, 3, 4, -1].map((nth) => ({ value: nth, label: t(`when.nth_${nth === -1 ? 'last' : nth}`) }))} />}</Field>
                    )}
                    {rule.type !== 'biweekly' && (
                        <Field label={t('when.weekday')}>{(id) => <Select id={id} value={rule.weekday ?? 4} onChange={(day) => onChange({ ...rule, weekday: Number(day) })} options={[1, 2, 3, 4, 5, 6, 0].map((day) => ({ value: day, label: weekday(day, locale) }))} />}</Field>
                    )}
                    <Field label={t('when.time')} wrong={wrong['rule.time']}>{(id, about) => <Input id={id} aria-describedby={about} type='time' value={rule.time ?? ''} onChange={(event) => onChange({ ...rule, time: event.target.value.slice(0, 5) })} />}</Field>
                    <Field label={t('when.zone')} wrong={wrong['rule.zone']}>{(id, about) => <Select id={id} aria-describedby={about} value={rule.zone ?? 'UTC'} onChange={(zone) => onChange({ ...rule, zone: String(zone) })} options={zones(rule.zone ?? '').map((zone) => ({ value: zone, label: zone }))} />}</Field>
                </div>
            )}
            <div className='rustt-field' aria-live='polite'>
                <span className='rustt-label'>{t('when.next')}</span>
                <ul className='rustt-dates'>
                    {(complete ? dates.data?.dates : [])?.slice(0, 4).map((date) => (
                        <li key={date}>{exactly(date, locale)}</li>
                    ))}
                </ul>
                <p className='rustt-quiet'>{t('when.yours', { zone: apart(here()) })}</p>
                {complete && !wrong['rule.zone'] && <Wrong error={dates.error} />}
            </div>
        </>
    );
}

function Check({ wish, map, files, commands, look, now }: { commands: string[]; wish: Wish; map: MapWish; files: { name: string; size: number }[]; look: Look; now: boolean }) {
    const { t } = useWords();
    const say = useRule();
    const size = map.size ? t('check.size', { size: map.size }) : '';
    const freed = now && look.backup === 'full' ? look.backups.find((one) => one.id === wish.free) : undefined;
    return (
        <>
            {now && <Alert type='warning'>{t(look.state === 'offline' ? 'check.warn_off' : 'check.warn')}</Alert>}
            <dl className='rustt-facts'>
                {!now && <Fact name={t('form.when')}>{say(wish.rule)}</Fact>}
                <Fact name={t('form.what')}>
                    {t(`kinds.${wish.kind}`)}
                    <span className='rustt-quiet rustt-line'>{t('check.files', { count: files.length, size: apart(bytesToString(files.reduce((all, one) => all + one.size, 0))), folder: apart(look.folder) })}</span>
                    <ul className='rustt-files rustt-long' tabIndex={0} aria-label={t('form.what')}>
                        {files.map((one) => (
                            <li key={one.name}>
                                <bdi>{one.name}</bdi>
                                <span>{bytesToString(one.size)}</span>
                            </li>
                        ))}
                    </ul>
                    <p className='rustt-quiet'>{t(now ? 'check.now' : 'check.later')}</p>
                </Fact>
                {wish.data.length > 0 && (
                    <Fact name={t('what.data')}>
                        <bdi>{wish.data.join(', ')}</bdi>
                    </Fact>
                )}
                <Fact name={t('form.map')}>
                    {t(`map.${map.mode}`)}
                    {map.mode === 'this' && ` ${map.seed}`}
                    {map.mode === 'list' && ` (${t('check.seeds', { count: map.seeds?.length ?? 0 })})`}
                    {map.mode === 'own' && (
                        <>
                            {' '}
                            <bdi dir='ltr'>{map.url}</bdi>
                        </>
                    )}
                    {size && `, ${size}`}
                </Fact>
                <Fact name={t('form.minutes')}>
                    {wish.minutes.length
                        ? [...wish.minutes]
                              .sort((a, b) => b - a)
                              .map((one) => t('form.minute', { count: one }))
                              .join(', ')
                        : t('check.no_minutes')}
                </Fact>
                <Fact name={t('form.backup')}>
                    {t(wish.backup ? 'yes' : 'no')}
                    {wish.backup && (now ? freed : true) && (
                        <span className='rustt-quiet rustt-line'>{freed ? t('history.freed', { name: apart(freed.name) }) : `${t('form.room_then')}: ${t(`form.full_${wish.full}`)}`}</span>
                    )}
                </Fact>
                {commands.length > 0 && (
                    <Fact name={t('form.commands')}>
                        <bdi dir='ltr' className='rustt-line'>{commands.join('; ')}</bdi>
                    </Fact>
                )}
                <Fact name={t('form.start')}>{t(wish.start ? 'yes' : 'no')}</Fact>
            </dl>
            <p className='rustt-quiet'>{t('check.kept')}</p>
        </>
    );
}
