import { cn } from 'cn';
import { formatNumber } from '../../lib/number';

export const MESSAGE_LENGTH = 5000;

export function TextLength({ length }: { length: number }) {
    const isShown = length > MESSAGE_LENGTH - 1000;

    return (
        <span
            aria-live="polite"
            className={cn(
                'text-[length:var(--text-micro)] tabular-nums',
                length > MESSAGE_LENGTH ? 'text-red-600 dark:text-red-400' : length > MESSAGE_LENGTH - 100 ? 'text-amber-600 dark:text-amber-400' : 'text-gray-500 dark:text-gray-400',
            )}
        >
            {isShown && `${formatNumber(length)} / ${formatNumber(MESSAGE_LENGTH)}`}
        </span>
    );
}
