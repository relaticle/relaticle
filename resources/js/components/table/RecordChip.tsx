import { useState } from 'react';
import { PathIcon } from '../PathIcon';

const SIZES = { sm: ['size-5', 'size-3'], md: ['size-6', 'size-3.5'], lg: ['size-10', 'size-5'] };

type Props = { name: string; image?: string | null; icon?: string | null; shape?: string; size?: keyof typeof SIZES };

/** One record as its picture, or its icon, and its name. */
export function RecordChip({ name, image, icon, shape = 'rounded-full', size = 'sm' }: Props) {
    const [broken, setBroken] = useState(false);
    const [outer, inner] = SIZES[size] as [string, string];
    const box = `shrink-0 ${outer} ring-1 ring-gray-950/5 dark:ring-white/10 ${shape}`;

    return (
        <span className="fi-record-chip inline-flex min-w-0 max-w-full items-center gap-2 align-middle">
            {image && !broken ? (
                <img src={image} alt="" className={`object-cover ${box}`} onError={() => setBroken(true)} />
            ) : (
                icon && (
                    <span data-record-icon className={`flex items-center justify-center bg-gray-100 text-gray-600 dark:bg-white/5 dark:text-gray-300 ${box}`}>
                        <PathIcon d={icon} className={inner} />
                    </span>
                )
            )}
            <span className="truncate">{name}</span>
        </span>
    );
}
