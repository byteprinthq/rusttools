import { Puzzle } from 'lucide-react';
import { useState } from 'react';

/** The picture a plugin has on umod.org, from the panel itself. Without one a quiet sign keeps its place, so the list never jumps. */
export function Icon({ url }: { url?: string | null }) {
    const [broken, setBroken] = useState(false);
    return url && !broken ? <img className='rustt-icon' src={url} alt='' width={40} height={40} loading='lazy' decoding='async' onError={() => setBroken(true)} /> : <Puzzle className='rustt-icon rustt-icon-none' aria-hidden />;
}
