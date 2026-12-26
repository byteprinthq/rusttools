import { useQuery } from '@tanstack/react-query';
import type { MouseEvent } from 'react';
import { useApi, type Body } from './api';
import { useWords } from './words';

export interface Places {
    size: number;
    places: [string, number, number][];
}
/** As many whole squares of at least this as fit across; the game stretches them to the edge of the world. */
const CELL = 146.28572;

export function usePlaces(on: boolean) {
    const api = useApi();
    return useQuery({ queryKey: api.key('map'), queryFn: () => api.get<Places>('/map'), enabled: on, staleTime: 3_600_000, retry: false });
}

/** Where somebody is, on a plain square with the grid of the game: north is up, as on its map. A press on it chooses a place. */
export function Square({ map, body, name, onPlace }: { map: Places; body: Body; name: string; onPlace?: (x: number, z: number) => void }) {
    const { t } = useWords();
    const { size, places } = map;
    if (!size) return null;
    const half = size / 2;
    const cells = Math.max(1, Math.floor(size / CELL));
    const cell = size / cells;
    const press = (event: MouseEvent<SVGSVGElement>) => {
        const box = event.currentTarget.getBoundingClientRect();
        onPlace?.(Math.round(((event.clientX - box.left) / box.width - 0.5) * size), Math.round((0.5 - (event.clientY - box.top) / box.height) * size));
    };
    const x = Math.min(half, Math.max(-half, body.x));
    const z = Math.min(half, Math.max(-half, body.z));
    return (
        <div className='rustt-square' dir='ltr'>
            <svg viewBox={`${-half} ${-half} ${size} ${size}`} role='img' aria-label={t('person.on_map', { name, grid: body.grid })} onClick={onPlace && press} data-press={onPlace ? '' : undefined}>
                <g className='rustt-square-grid'>
                    {Array.from({ length: cells - 1 }, (_, n) => (
                        <path key={n} d={`M${-half + (n + 1) * cell} ${-half}v${size}M${-half} ${-half + (n + 1) * cell}h${size}`} vectorEffect='non-scaling-stroke' />
                    ))}
                </g>
                {places.filter(([, px, pz]) => Math.abs(px) <= half && Math.abs(pz) <= half).map(([place, px, pz], n) => (
                    <circle key={n} cx={px} cy={-pz} r={size / 110} className='rustt-square-place'>
                        <title>{place}</title>
                    </circle>
                ))}
                <circle cx={x} cy={-z} r={size / 38} className='rustt-square-ring' />
                <circle cx={x} cy={-z} r={size / 75} className='rustt-square-person' />
            </svg>
        </div>
    );
}

/** The place of the map somebody is nearest to, for whoever does not know the grid by heart. */
export function nearest(map: Places | undefined, body: Body): { name: string; far: number } | null {
    let best: { name: string; far: number } | null = null;
    for (const [name, x, z] of map?.places ?? []) {
        const far = Math.round(Math.hypot(x - body.x, z - body.z));
        if (!best || far < best.far) best = { name, far };
    }
    return best;
}
