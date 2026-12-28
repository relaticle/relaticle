import { useState } from 'react';
import { PathIcon } from '../PathIcon';

type Props = { name: string; image?: string | null; icon?: string | null; shape?: string };

/** One record as its picture, or its icon, and its name. */
export function RecordChip({ name, image, icon, shape = 'rounded-full' }: Props) {
    const [broken, setBroken] = useState(false);
    const box = `shrink-0 size-5 ring-1 ring-gray-950/5 dark:ring-white/10 ${shape}`;

    return (
        <span className="fi-record-chip inline-flex min-w-0 max-w-full items-center gap-2 align-middle">
            {image && !broken ? (
                <img src={image} alt="" className={`object-cover ${box}`} onError={() => setBroken(true)} />
            ) : (
                icon && (
                    <span data-record-icon className={`flex items-center justify-center bg-gray-100 text-gray-600 dark:bg-white/5 dark:text-gray-300 ${box}`}>
                        <PathIcon d={icon} className="size-3" />
                    </span>
                )
            )}
            <span className="truncate">{name}</span>
        </span>
    );
}
