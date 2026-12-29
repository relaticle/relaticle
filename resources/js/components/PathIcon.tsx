import type { ComponentProps } from 'react';

export function PathIcon({ d, ...svg }: { d: string } & ComponentProps<'svg'>) {
    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.75"
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
            {...svg}
        >
            <path d={d} />
        </svg>
    );
}
