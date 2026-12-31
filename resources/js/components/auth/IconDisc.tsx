import { cn } from 'cn';
import type { ReactNode } from 'react';

const TONES = {
    primary: 'bg-primary-50 text-primary-600 dark:bg-primary-500/10 dark:text-primary-400',
    danger: 'bg-danger-50 text-danger-600 dark:bg-danger-500/10 dark:text-danger-400',
    neutral: 'bg-gray-100 text-gray-500 dark:bg-gray-500/20 dark:text-gray-400',
};

export const IconDisc = ({ tone = 'primary', children }: { tone?: keyof typeof TONES; children: ReactNode }) => <span className={cn('flex size-12 items-center justify-center rounded-full [&>svg]:size-6', TONES[tone])}>{children}</span>;
