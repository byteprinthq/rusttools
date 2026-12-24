/**
 * Reads JSON together with the place of every value in the text, so that a form can change one value and leave all the rest
 * exactly as the plugin wrote it. Writing the whole file again would turn 5.0 into 5 and round a SteamID, which has 17 figures.
 */
export type Kind = 'text' | 'number' | 'switch' | 'nothing' | 'list' | 'group';

export interface Value {
    kind: Kind;
    /** The place in the text, from the first character to after the last. */
    from: number;
    to: number;
    /** What a text says, or a number exactly as it is written. */
    said: string;
    /** What is inside a list or a group. */
    inside: { name: string; value: Value }[];
}

const DEEPEST = 100;

/** The value, or how far the text made sense. */
function scan(text: string): Value | number {
    let at = text.charCodeAt(0) === 0xfeff ? 1 : 0;

    const space = () => {
        while (at < text.length && ' \t\r\n'.includes(text[at]!)) at++;
    };
    const word = (): string => {
        const from = at;
        for (at++; text[at] !== '"'; at++) {
            if (at >= text.length) throw new Error('open text');
            if (text[at] === '\\') at++;
        }
        at++;
        return JSON.parse(text.slice(from, at)) as string;
    };
    const many = (end: string, one: (n: number) => { name: string; value: Value }) => {
        const inside: Value['inside'] = [];
        at++;
        space();
        if (text[at] === end) {
            at++;
            return inside;
        }
        for (;;) {
            space();
            inside.push(one(inside.length));
            space();
            const next = text[at++];
            if (next === end) return inside;
            if (next !== ',') throw new Error('no comma');
        }
    };
    const value = (deep: number): Value => {
        if (deep > DEEPEST) throw new Error('too deep');
        space();
        const from = at;
        const made = (kind: Kind, said = '', inside: Value['inside'] = []): Value => ({ kind, from, to: at, said, inside });
        const first = text[at];
        if (first === '"') {
            const said = word();
            return made('text', said);
        }
        if (first === '[') {
            const inside = many(']', (n) => ({ name: String(n + 1), value: value(deep + 1) }));
            return made('list', '', inside);
        }
        if (first === '{') {
            const inside = many('}', () => {
                if (text[at] !== '"') throw new Error('no name');
                const name = word();
                space();
                if (text[at++] !== ':') throw new Error('no colon');
                return { name, value: value(deep + 1) };
            });
            return made('group', '', inside);
        }
        const plain = /^(?:true|false|null|-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?)/.exec(text.slice(at, at + 400))?.[0];
        if (!plain) throw new Error('not a value');
        at += plain.length;
        return made(plain === 'null' ? 'nothing' : plain === 'true' || plain === 'false' ? 'switch' : 'number', plain);
    };

    try {
        const whole = value(0);
        space();
        return at === text.length ? whole : at;
    } catch {
        return Math.min(at, text.length);
    }
}

export function read(text: string): Value | null {
    const found = scan(text);
    return typeof found === 'number' ? null : found;
}

export const isNumber = (said: string) => /^-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?$/.test(said);

/** The text with new words in the place of one value. */
export const put = (text: string, value: Value, said: string) => text.slice(0, value.from) + said + text.slice(value.to);

/** A password or key the server keeps back: only a place with a number comes here, and going back it becomes the real word again. */
export const covered = (said: string) => /^•{8}\d+$/.test(said);
export const uncover = (text: string, words: string[]) => text.replace(/"•{8}(\d+)"/g, (all, n: string) => words[Number(n) - 1] ?? all);

/** One more or one less in a list. A new one is a copy of the last: it has the right form. */
export function more(text: string, list: Value): string {
    const last = list.inside.at(-1)?.value;
    if (!last) return put(text, list, '[""]');
    const copy = covered(last.said) ? '""' : text.slice(last.from, last.to);
    const before = list.inside.at(-2)?.value;
    const between = before ? text.slice(before.to, last.from) : `,${text.slice(list.from + 1, last.from)}`;
    return text.slice(0, last.to) + between + copy + text.slice(last.to);
}

export function less(text: string, list: Value, n: number): string {
    const one = list.inside[n]!.value;
    const next = list.inside[n + 1]?.value;
    const before = list.inside[n - 1]?.value;
    if (next) return text.slice(0, one.from) + text.slice(next.from);
    if (before) return text.slice(0, before.to) + text.slice(one.to);
    return put(text, list, '[]');
}

/** Where a text that is no JSON stops making sense, as a line. */
export function wrongLine(text: string): number | null {
    const found = scan(text);
    return typeof found === 'number' ? text.slice(0, found).split('\n').length : null;
}
