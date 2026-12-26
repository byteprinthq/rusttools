import { Button, Card, Dialog, Input, NumberInput, Tooltip } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useMemo, useRef, useState, type KeyboardEvent } from 'react';
import { useApi, type Item, type Now, type Part, type Slots } from './api';
import { mark } from './mark';
import { signOf, Thing } from './things';
import { Box, Fact, Field, Pending, Shut, Sure, Wrong } from './ui';
import { apart, number, useWords } from './words';
import type { Doing } from './One';

/** The slots of the game: how many each part has, and how many stand in a row. */
const parts: Record<Part, { least: number; row: number }> = { wear: { least: 7, row: 8 }, belt: { least: 6, row: 6 }, main: { least: 24, row: 6 }, pack: { least: 0, row: 6 } };
type Goods = [short: string, name: string | null, group: number | null, stack: number | null];

/** What somebody wears and carries, slot by slot as in the game. */
export function Bag({ bag, doing, may }: { bag: NonNullable<Now['bag']>; doing: Doing; may: boolean }) {
    const { t } = useWords();
    const [open, setOpen] = useState<{ part: Part; item: Item } | null>(null);
    const [asking, setAsking] = useState<Part | 'all' | null>(null);
    const [gives, setGives] = useState(false);
    const full = (one: Slots | null) => (one?.items.length ?? 0) > 0;
    const any = Object.values(bag).some(full);
    return (
        <Card
            title={t('bag.title')}
            className='rustt-bags'
            actions={
                may ? (
                    <Button size='small' isSecondary onClick={() => setGives(true)}>
                        {t('bag.give')}
                    </Button>
                ) : undefined
            }
        >
            <div className='rustt-stack'>
                {!may && <p className='rustt-quiet'>{t('bag.look_only')}</p>}
                {(['wear', 'belt', 'main', 'pack'] as const).map((part) => {
                    const slots = bag[part];
                    if (!slots) return null;
                    return (
                        <div key={part}>
                            <div className='rustt-bag-top'>
                                <h3>{t(`bag.${part}`)}</h3>
                                {may && full(slots) && (
                                    <Button.Text className='rustt-text' size='small' onClick={() => setAsking(part)}>
                                        {t('bag.empty')}
                                    </Button.Text>
                                )}
                            </div>
                            <Grid part={part} slots={slots} onOpen={(item) => setOpen({ part, item })} />
                        </div>
                    );
                })}
                {may && any && (
                    <div>
                        <Button.Text className='rustt-text' size='small' onClick={() => setAsking('all')}>
                            {t('bag.empty_all')}
                        </Button.Text>
                    </div>
                )}
            </div>
            {open && <Look {...open} doing={doing} may={may} onClose={() => setOpen(null)} />}
            {gives && <Give doing={doing} onClose={() => setGives(false)} />}
            <Sure open={asking !== null} title={t(asking === 'all' ? 'bag.empty_all' : 'bag.empty_title', { part: asking && asking !== 'all' ? t(`bag.${asking}`) : '' })} go={t('bag.empty')} pending={doing.isPending} error={doing.error} onClose={() => { doing.reset(); setAsking(null); }} onGo={() => doing.mutate({ do: 'empty', part: asking! }, { onSuccess: () => setAsking(null) })}>
                {t('bag.empty_ask')}
            </Sure>
        </Card>
    );
}

/** One stop for the Tab key and arrows inside, as in the game's own grid. It reads from the left in every language, like the game. */
function Grid({ part, slots, onOpen }: { part: Part; slots: Slots; onOpen: (item: Item) => void }) {
    const { t, locale } = useWords();
    const box = useRef<HTMLDivElement>(null);
    const [at, setAt] = useState(0);
    const by = useMemo(() => new Map(slots.items.map((one) => [one[0], one])), [slots]);
    // A modded server can have more slots, and hidden ones hold things too.
    const count = Math.min(120, Math.max(parts[part].least, slots.size, ...slots.items.map((one) => one[0] + 1)));
    const move = (event: KeyboardEvent) => {
        const wide = getComputedStyle(box.current!).gridTemplateColumns.split(' ').length;
        const step = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: wide, ArrowUp: -wide, Home: -at, End: count - 1 - at }[event.key];
        if (step === undefined) return;
        event.preventDefault();
        const next = Math.min(count - 1, Math.max(0, at + step));
        setAt(next);
        (box.current?.children[next] as HTMLElement | undefined)?.focus();
    };
    return (
        <div ref={box} className='rustt-grid' data-part={part} dir='ltr' role='group' aria-label={t(`bag.${part}`)} onKeyDown={move}>
            {Array.from({ length: count }, (_, place) => {
                const item = by.get(place);
                const common = { className: 'rustt-slot', tabIndex: place === at ? 0 : -1, onFocus: () => setAt(place) };
                if (!item) return <button key={place} type='button' {...common} data-empty aria-disabled aria-label={t('bag.slot_free', { num: place + 1 })} />;
                const [, , short, name, amount, condition, most, plan] = item;
                const part_left = condition !== null && most ? Math.min(1, Math.max(0, condition / most)) : null;
                return (
                    <Tooltip key={place} placement='top' delay={120} content={<span>{plan ? t('bag.plan', { name: apart(plan) }) : name}{amount > 1 && ` ${number(amount, locale)}`}</span>}>
                        <button type='button' {...common} aria-label={`${plan ? t('bag.plan', { name: plan }) : name}, ${number(amount, locale)}`} onClick={() => onOpen(item)}>
                            <Thing short={plan ? 'blueprint' : short} />
                            {signOf(short).sign === 'thing' && !plan && <span className='rustt-slot-name'>{name}</span>}
                            {amount > 1 && <span className='rustt-slot-count' aria-hidden>{number(amount, locale)}</span>}
                            {part_left !== null && (
                                <span className='rustt-slot-wear' data-tone={part_left > 0.5 ? 'good' : part_left > 0.2 ? 'some' : 'bad'} aria-hidden>
                                    <span style={{ transform: `scaleY(${part_left})` }} />
                                </span>
                            )}
                        </button>
                    </Tooltip>
                );
            })}
        </div>
    );
}

/** One thing, with everything known about it and a way to take it out. */
function Look({ part, item, doing, may, onClose }: { part: Part; item: Item; doing: Doing; may: boolean; onClose: () => void }) {
    const { t, locale } = useWords();
    const [, uid, short, name, amount, condition, most, plan] = item;
    const [take, setTake] = useState<number>(amount);
    const close = () => {
        doing.reset();
        onClose();
    };
    return (
        <Box open onClose={close} title={plan ? t('bag.plan', { name: apart(plan) }) : name} busy={doing.isPending}>
            <div ref={mark} className='rustt-form'>
                <div className='rustt-look'>
                    <Thing short={plan ? 'blueprint' : short} />
                    <dl className='rustt-facts'>
                        <Fact name={t('bag.short')}>
                            <bdi dir='ltr'>{short}</bdi>
                        </Fact>
                        <Fact name={t('bag.where')}>{t(`bag.${part}`)}</Fact>
                        <Fact name={t('bag.amount')}>{number(amount, locale)}</Fact>
                        {condition !== null && most !== null && <Fact name={t('bag.condition')}>{t('strip.of', { num: number(condition, locale), most: number(most, locale) })}</Fact>}
                    </dl>
                </div>
                {may && amount > 1 && (
                    <Field label={t('bag.take_amount')}>{(id) => <NumberInput id={id} value={take} min={1} max={amount} onValueChange={(value: number | null) => setTake(Math.min(amount, Math.max(1, Number(value) || 1)))} />}</Field>
                )}
                <Wrong error={doing.error} />
            </div>
            <Dialog.Footer>
                <Shut busy={doing.isPending} />
                {may && (
                    <Button color='red' isLoading={doing.isPending} onClick={() => doing.mutate({ do: 'take', uid, amount: take }, { onSuccess: close })}>
                        {t('bag.take')}
                    </Button>
                )}
            </Dialog.Footer>
        </Box>
    );
}

/** Any item of the game, found by its name or by the short one the console uses. */
export function Give({ doing, onClose }: { doing: Doing; onClose: () => void }) {
    const { t, locale } = useWords();
    const api = useApi();
    const goods = useQuery({ queryKey: api.key('items'), queryFn: () => api.get<{ items: Goods[]; named: boolean }>('/items'), staleTime: 3_600_000, retry: false });
    const [search, setSearch] = useState('');
    const [picked, setPicked] = useState<Goods | null>(null);
    const [amount, setAmount] = useState(1);
    const words = search.trim().toLowerCase();
    const found = useMemo(() => {
        const all = goods.data?.items ?? [];
        if (!words) return all;
        const rank = ([short, name]: Goods) => {
            const said = (name ?? '').toLowerCase();
            return said === words || short === words ? 0 : said.startsWith(words) || short.startsWith(words) ? 1 : said.includes(words) || short.includes(words) ? 2 : 3;
        };
        return all.map((one) => [rank(one), one] as const).filter(([rank]) => rank < 3).sort((a, b) => a[0] - b[0]).map(([, one]) => one);
    }, [goods.data, words]);
    const close = () => {
        doing.reset();
        onClose();
    };
    return (
        <Box open onClose={close} title={t('bag.give')} dirty={picked !== null} busy={doing.isPending}>
            <form
                ref={mark}
                className='rustt-form'
                id='rustt-give'
                onSubmit={(event) => {
                    event.preventDefault();
                    if (picked) doing.mutate({ do: 'give', item: picked[0], amount }, { onSuccess: close });
                }}
            >
                {!goods.data ? (
                    <Pending error={goods.error} again={() => void goods.refetch()} />
                ) : goods.data.items.length === 0 ? (
                    <p className='rustt-none'>{t('bag.no_items')}</p>
                ) : (
                    <>
                        <Field label={t('bag.which')} help={goods.data.named ? undefined : t('bag.unnamed')}>
                            {(id, about) => <Input id={id} aria-describedby={about} type='search' autoFocus value={search} onChange={(event) => setSearch(event.target.value)} />}
                        </Field>
                        <ul className='rustt-goods' aria-label={t('bag.which')}>
                            {found.slice(0, 60).map((one) => (
                                <li key={one[0]}>
                                    <button type='button' aria-pressed={picked?.[0] === one[0]} onClick={() => setPicked(one)}>
                                        <Thing short={one[0]} group={one[2]} />
                                        <span>
                                            <bdi>{one[1] ?? one[0]}</bdi>
                                            {one[1] && <bdi className='rustt-quiet' dir='ltr'>{one[0]}</bdi>}
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                        {found.length === 0 && <p className='rustt-none'>{t('nothing_found')}</p>}
                        {found.length > 60 && <p className='rustt-quiet'>{t('bag.more', { count: found.length - 60 })}</p>}
                        <Field label={t('bag.amount')} help={picked?.[3] ? t('bag.stack', { num: number(picked[3], locale) }) : undefined}>
                            {(id, about) => <NumberInput id={id} aria-describedby={about} value={amount} min={1} max={100000} onValueChange={(value: number | null) => setAmount(Math.min(100000, Math.max(1, Number(value) || 1)))} />}
                        </Field>
                    </>
                )}
                <Wrong error={doing.error} />
            </form>
            <Dialog.Footer>
                <Shut busy={doing.isPending} />
                <Button type='submit' form='rustt-give' disabled={!picked} isLoading={doing.isPending}>
                    {t('bag.give_go')}
                </Button>
            </Dialog.Footer>
        </Box>
    );
}
