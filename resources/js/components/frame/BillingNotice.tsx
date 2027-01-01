import { cn } from 'cn';
import { CircleArrowUp } from 'lucide-react';
import type { Frame } from '../../lib/frame';
import { SidebarRow } from './SidebarRow';
import { openUpgrade } from './Upgrade';

// A failure gets a solid button, and an offer keeps the quieter outline.
const urgentLook = 'border-transparent bg-danger-600 px-2 py-1 text-white group-hover/row:bg-danger-500';
const offerLook =
    'border-gray-200 px-1.5 py-0.5 text-gray-600 group-hover/row:border-gray-300 group-hover/row:text-gray-900 dark:border-white/10 dark:text-gray-300 dark:group-hover/row:text-white';

export function BillingNotice({ label, action, isUrgent, url, opensPlans }: NonNullable<Frame['billing']>) {
    return (
        <SidebarRow
            icon={<CircleArrowUp />}
            label={label}
            href={url ?? undefined}
            onClick={opensPlans ? openUpgrade : undefined}
            end={<span className={cn('shrink-0 rounded-md border text-xs font-medium transition', isUrgent ? urgentLook : offerLook)}>{action}</span>}
        />
    );
}
