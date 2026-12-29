import { useState } from 'react';
import { PathIcon } from '../PathIcon';

const SIZES = { sm: ['size-5', 'size-3'], md: ['size-6', 'size-3.5'], row: ['size-8', 'size-4'], lg: ['size-10', 'size-5'], xl: ['size-12', 'size-5'] };

type Props = { name: string; image?: string | null; icon?: string | null; shape?: string; size?: keyof typeof SIZES };

export function RecordChip({ name, image, icon, shape, size }: Props) {
    return (
        <span className="inline-flex min-w-0 max-w-full items-center gap-2 align-middle">
            <RecordTile image={image} icon={icon} shape={shape} size={size} />
            <span className="truncate">{name}</span>
        </span>
    );
}

export function RecordTile({ image, icon, shape = 'rounded-full', size = 'sm' }: Omit<Props, 'name'>) {
    const [broken, setBroken] = useState(false);
    const [outer, inner] = SIZES[size] as [string, string];
    const box = `shrink-0 ${outer} ring-1 ring-gray-950/5 dark:ring-white/10 ${shape}`;

    if (image && !broken) {
        return <img src={image} alt="" className={`object-cover ${box}`} onError={() => setBroken(true)} />;
    }

    return (
        icon && (
            <span data-record-icon className={`flex items-center justify-center bg-gray-100 text-gray-600 dark:bg-white/5 dark:text-gray-300 ${box}`}>
                <PathIcon d={icon} className={inner} />
            </span>
        )
    );
}
