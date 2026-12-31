import { useState } from 'react';
import { cn } from 'cn';
import { PathIcon } from '../PathIcon';
import type { Option } from './types';

export function FilterMark({ option, isSmall = false }: { option: Option; isSmall?: boolean }) {
    const [broken, setBroken] = useState(false);

    if (!option.image && !option.icon) {
        return null;
    }

    return (
        <span
            data-filter-mark
            className={cn('grid shrink-0 place-items-center overflow-hidden bg-gray-100 text-muted-foreground dark:bg-white/10', isSmall ? 'size-4' : 'size-5', option.circular === false ? 'rounded-md' : 'rounded-full')}
        >
            {option.image && !broken ? (
                <img src={option.image} alt="" loading="lazy" className="size-full object-cover" onError={() => setBroken(true)} />
            ) : (
                option.icon && <PathIcon d={option.icon} className={isSmall ? 'size-3!' : 'size-3.5!'} />
            )}
        </span>
    );
}
