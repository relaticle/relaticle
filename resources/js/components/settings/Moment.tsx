import type { ReactNode } from 'react';
import { Hint } from '@/components/ui/tooltip';

export type MomentText = { text: string; full: string };

// "2 weeks ago", with the date and the time on hover.
export const Moment = ({ text, full }: MomentText) => (
    <Hint text={full}>
        <span className="inline-block min-w-20 whitespace-normal">{text}</span>
    </Hint>
);

export const orNever = (value: ReactNode, never: string) => value ?? <span className="text-gray-500 dark:text-gray-400">{never}</span>;
