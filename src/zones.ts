/** The time zones the browser knows, and the one that is chosen even if it does not. */
export const zones = (chosen: string): string[] => {
    const all = ['UTC', ...Intl.supportedValuesOf('timeZone')];
    return all.includes(chosen) || !chosen ? all : [chosen, ...all];
};

export const here = () => Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
