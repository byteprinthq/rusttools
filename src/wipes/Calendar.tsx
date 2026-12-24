import { Card, cn } from '@pterodactyl/sdk';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useState } from 'react';
import type { WipeKind } from '../api';
import { Plain } from '../ui';
import { useWords, weekday } from '../words';

export interface Day {
    at: string;
    kind: WipeKind;
    past: boolean;
}

/** The day the week begins with where the reader lives: 0 is Sunday. */
function begins(locale: string): number {
    const place = new Intl.Locale(locale) as Intl.Locale & { getWeekInfo?: () => { firstDay: number }; weekInfo?: { firstDay: number } };
    return ((place.getWeekInfo?.() ?? place.weekInfo)?.firstDay ?? 1) % 7;
}

const same = (a: Date, b: Date) => a.toDateString() === b.toDateString();

/** A month with its wipes, on the clock of the reader. What the dots mean stands below in words. */
export function Calendar({ days }: { days: Day[] }) {
    const { t, locale } = useWords();
    const today = new Date();
    const [step, setStep] = useState(0);
    const month = new Date(today.getFullYear(), today.getMonth() + step, 1);
    const first = begins(locale);
    const empty = (month.getDay() - first + 7) % 7;
    const long = new Date(month.getFullYear(), month.getMonth() + 1, 0).getDate();
    const here = days.filter((day) => new Date(day.at).getMonth() === month.getMonth() && new Date(day.at).getFullYear() === month.getFullYear()).sort((a, b) => (a.at < b.at ? -1 : 1));
    const time = new Intl.DateTimeFormat(locale, { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
    const digit = new Intl.NumberFormat(locale);

    return (
        <Card
            className='rustt-calendar'
            title={new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(month)}
            actions={
                <div className='rustt-turns'>
                    <Plain label={t('calendar.before')} disabled={step <= -12} onClick={() => setStep(step - 1)}>
                        <ChevronLeft aria-hidden />
                    </Plain>
                    <Plain label={t('calendar.after')} disabled={step >= 11} onClick={() => setStep(step + 1)}>
                        <ChevronRight aria-hidden />
                    </Plain>
                </div>
            }
        >
            <div aria-hidden className='rustt-month' key={step}>
                {Array.from({ length: 7 }, (_, n) => (
                    <span key={n} className='rustt-weekday'>
                        {weekday((first + n) % 7, locale, 'short')}
                    </span>
                ))}
                {Array.from({ length: long }, (_, n) => {
                    const day = new Date(month.getFullYear(), month.getMonth(), n + 1);
                    const on = here.filter((one) => same(new Date(one.at), day));
                    return (
                        <span key={n} className='rustt-day' data-today={same(day, today) || undefined} data-on={on.length > 0 || undefined} style={n === 0 ? { gridColumnStart: empty + 1 } : undefined}>
                            {digit.format(n + 1)}
                            <span className='rustt-marks'>
                                {on.slice(0, 3).map((one, n) => (
                                    <span key={n} className={cn('rustt-mark', `rustt-mark-${one.kind}`, one.past && 'rustt-mark-past')} />
                                ))}
                            </span>
                        </span>
                    );
                })}
            </div>
            {here.length === 0 ? (
                <p className='rustt-quiet'>{t('calendar.none')}</p>
            ) : (
                <ul className='rustt-legend rustt-long'>
                    {here.map((one, n) => (
                        <li key={n}>
                            <span aria-hidden className={cn('rustt-mark', `rustt-mark-${one.kind}`, one.past && 'rustt-mark-past')} />
                            <time dateTime={one.at}>{time.format(new Date(one.at))}</time>
                            <span className='rustt-quiet'>{one.past ? t('calendar.was', { kind: t(`kinds.${one.kind}`) }) : t(`kinds.${one.kind}`)}</span>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}
