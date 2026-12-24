import type { Rule } from '../api';
import { apart, useWords, weekday } from '../words';

/** A rule as a sentence: "Every Thursday at 19:00 (Europe/London)". */
export function useRule(): (rule: Rule) => string {
    const { t, locale } = useWords();
    return (rule) => {
        const about = { time: rule.time ?? '', zone: apart(rule.zone ?? ''), day: weekday(rule.weekday ?? 0, locale), count: rule.after ?? 0 };
        if (rule.type === 'forced') return rule.after ? t('rule.forced_after', about) : t('rule.forced');
        if (rule.type === 'biweekly') return t('rule.biweekly', { ...about, day: weekday(new Date(`${rule.first}T00:00:00Z`).getUTCDay(), locale) });
        if (rule.type === 'monthly') return t(`rule.monthly_${rule.nth === -1 ? 'last' : rule.nth}`, about);
        return t('rule.weekly', about);
    };
}
