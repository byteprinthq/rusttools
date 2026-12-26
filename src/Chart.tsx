import { memo, useId, useMemo, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import type { Point } from './api';
import { useWords } from './words';

export interface Line {
    /** Which number of a Point. */
    at: 1 | 2 | 3 | 4 | 5 | 6;
    name: string;
}

const HIGH = 120;
const WIDE = 600;
const TOP = 10;

/** A round top for the axis: 1, 2, 4, 5 or 8 times a ten. */
const roof = (most: number) => {
    if (most <= 4) return 4;
    const ten = 10 ** Math.floor(Math.log10(most));
    return ([1, 2, 4, 5, 8, 10].find((step) => step * ten >= most) ?? 10) * ten;
};

/**
 * One figure over time. Drawn from left to right in every language. Where nothing was measured the line is broken: a server that was off had no
 * people, but nobody knows that it had none. The pointer and the arrow keys read single moments.
 */
export const Chart = memo(function Chart({ title, points, lines, step, from, to, say }: { title: string; points: Point[]; lines: Line[]; step: number; from: number; to: number; say: (value: number) => string }) {
    const { t, locale } = useWords();
    const id = useId();
    const box = useRef<SVGSVGElement>(null);
    const [at, setAt] = useState<number | null>(null);
    const top = useMemo(() => roof(Math.max(1, ...points.flatMap((one) => lines.map((line) => one[line.at])))), [points, lines]);
    const x = (time: number) => ((time - from) / (to - from)) * WIDE;
    const y = (value: number) => TOP + (1 - value / top) * (HIGH - TOP);
    const paths = useMemo(
        () =>
            lines.map((line) => {
                let last = 0;
                let path = '';
                let area = '';
                let began = 0;
                for (const one of points) {
                    const spot = `${x(one[0]).toFixed(1)} ${y(one[line.at]).toFixed(1)}`;
                    if (one[0] - last > step * 2.5) {
                        if (last) area += `L${x(last).toFixed(1)} ${HIGH}L${x(began).toFixed(1)} ${HIGH}Z`;
                        began = one[0];
                        path += `M${spot}h.01`;
                        area += `M${spot}`;
                    } else {
                        path += `L${spot}`;
                        area += `L${spot}`;
                    }
                    last = one[0];
                }
                if (last) area += `L${x(last).toFixed(1)} ${HIGH}L${x(began).toFixed(1)} ${HIGH}Z`;
                return { path, area };
            }),
        // eslint-disable-next-line
        [points, lines, step, from, to, top],
    );
    const point = at === null ? null : points[at];
    const nearest = (time: number) => {
        let [low, high] = [0, points.length - 1];
        while (low < high) {
            const middle = (low + high) >> 1;
            if (points[middle]![0] < time) low = middle + 1;
            else high = middle;
        }
        return low > 0 && time - points[low - 1]![0] < points[low]![0] - time ? low - 1 : low;
    };
    const move = (event: PointerEvent) => {
        const place = box.current!.getBoundingClientRect();
        if (points.length) setAt(nearest(from + ((event.clientX - place.left) / place.width) * (to - from)));
    };
    const key = (event: KeyboardEvent) => {
        const next = { ArrowLeft: (at ?? points.length) - 1, ArrowRight: (at ?? -1) + 1, Home: 0, End: points.length - 1 }[event.key];
        if (next === undefined || !points.length) return;
        event.preventDefault();
        setAt(Math.min(points.length - 1, Math.max(0, next)));
    };
    const days = to - from > 100_000;
    const clock = new Intl.DateTimeFormat(locale, days ? { day: 'numeric', month: 'short' } : { hour: '2-digit', minute: '2-digit' });
    const moment = new Intl.DateTimeFormat(locale, { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
    const last = points.at(-1);
    const shown = point ?? last;
    return (
        <figure className='rustt-chart'>
            <figcaption id={id}>
                <span className='rustt-label'>{title}</span>
                <span className='rustt-chart-now' aria-live={at === null ? undefined : 'polite'}>
                    {shown &&
                        lines.map((line, n) => (
                            <span key={line.at}>
                                {lines.length > 1 && <span className='rustt-key-line' data-line={n} aria-hidden />}
                                {lines.length > 1 && `${line.name} `}
                                <bdi className='rustt-number'>{say(shown[line.at])}</bdi>
                            </span>
                        ))}
                    {point && <span className='rustt-quiet rustt-number'>{moment.format(point[0] * 1000)}</span>}
                </span>
            </figcaption>
            <div dir='ltr' className='rustt-chart-field'>
                <span className='rustt-chart-top'>{say(top)}</span>
                <svg
                    ref={box}
                    viewBox={`0 0 ${WIDE} ${HIGH}`}
                    preserveAspectRatio='none'
                    role='img'
                    tabIndex={0}
                    aria-labelledby={id}
                    onPointerMove={move}
                    onPointerDown={move}
                    onPointerLeave={() => setAt(null)}
                    onBlur={() => setAt(null)}
                    onKeyDown={key}
                >
                    {[TOP, (TOP + HIGH) / 2, HIGH].map((line) => (
                        <path key={line} d={`M0 ${line}H${WIDE}`} className='rustt-chart-grid' vectorEffect='non-scaling-stroke' />
                    ))}
                    {lines.length === 1 && <path d={paths[0]!.area} className='rustt-chart-area' />}
                    {paths.map((one, n) => (
                        <path key={lines[n]!.at} d={one.path} data-line={n} className='rustt-chart-line' vectorEffect='non-scaling-stroke' />
                    ))}
                    {point && <path d={`M${x(point[0])} ${TOP}V${HIGH}`} className='rustt-chart-at' vectorEffect='non-scaling-stroke' />}
                </svg>
                <div className='rustt-chart-times' aria-hidden>
                    {[0, 1, 2, 3].map((n) => (
                        <span key={n}>{clock.format((from + ((to - from) * n) / 3) * 1000)}</span>
                    ))}
                </div>
            </div>
            {!points.length && <p className='rustt-quiet'>{t('figures.none')}</p>}
        </figure>
    );
});
