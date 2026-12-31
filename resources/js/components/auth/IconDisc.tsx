import { cn } from 'cn';
import type { LucideIcon } from 'lucide-react';

const TONES = {
    primary: 'bg-primary-50 text-primary-600 dark:bg-primary-500/10 dark:text-primary-400',
    danger: 'bg-danger-50 text-danger-600 dark:bg-danger-500/10 dark:text-danger-400',
};

export const IconDisc = ({ icon: Icon, tone = 'primary' }: { icon: LucideIcon; tone?: keyof typeof TONES }) => (
    <span className={cn('flex size-12 items-center justify-center rounded-full', TONES[tone])}>
        <Icon className="size-6" />
    </span>
);
