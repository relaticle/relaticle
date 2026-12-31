import { Mail, Send, UserPlus } from 'lucide-react';
import { useStrings } from '../../lib/strings';

const BENEFITS = [
    [UserPlus, 'benefit_records'],
    [Mail, 'benefit_timeline'],
    [Send, 'benefit_send'],
] as const;

// What a connected mailbox does for its owner.
export function Benefits({ className }: { className?: string }) {
    const t = useStrings();

    return (
        <ul className={className}>
            {BENEFITS.map(([Icon, key]) => (
                <li key={key} className="flex items-center gap-3 text-sm font-medium text-gray-700 not-first:mt-2.5 dark:text-gray-300">
                    <span className="flex size-7 shrink-0 items-center justify-center rounded-lg bg-gray-50 text-gray-500 ring-1 ring-gray-950/5 dark:bg-white/5 dark:text-gray-400 dark:ring-white/10">
                        <Icon className="size-4" />
                    </span>
                    {t(`email.${key}`)}
                </li>
            ))}
        </ul>
    );
}
