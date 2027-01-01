import { cn } from 'cn';
import { Badge } from '@/components/ui/badge';

const COLORS: Record<string, string> = {
    Scheduling: 'bg-sky-100 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300',
    Marketing: 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300',
    Invoice: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300',
    Support: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300',
    Sales: 'bg-violet-100 text-violet-700 dark:bg-violet-900/40 dark:text-violet-300',
    Notifications: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300',
    News: 'bg-orange-100 text-orange-700 dark:bg-orange-900/40 dark:text-orange-300',
};

export function CategoryBadge({ label, className }: { label: string; className?: string }) {
    return <Badge className={cn('rounded-md px-2 text-[11px]', COLORS[label] ?? 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300', className)}>{label}</Badge>;
}
