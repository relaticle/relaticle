import { cn } from 'cn';
import { Loader } from 'lucide-react';
import { useStrings } from '../../../lib/strings';
import { PathIcon } from '../../PathIcon';
import type { EmailLists } from './useEmailLists';

export function EmailTabs({ lists: { page, asked, shown, busy, openTab } }: { lists: EmailLists }) {
    const t = useStrings();

    return (
        <nav aria-label={t('emails.navigation_label')} className="flex items-center gap-1 overflow-x-auto border-b border-gray-200/60 px-4 py-3 max-sm:px-2 max-sm:py-1 lg:px-6 dark:border-white/10">
            {page.tabs.map(({ name, label, icon, count }) => {
                const isActive = asked.tab === name;
                const isOnItsWay = isActive && busy && shown.tab !== name;

                return (
                    <button
                        key={name}
                        type="button"
                        aria-current={isActive ? 'page' : undefined}
                        className={cn(
                            'flex shrink-0 items-center gap-2 rounded-lg px-3 py-1.5 text-sm font-medium transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset max-sm:min-h-11 max-sm:flex-1 max-sm:justify-center max-sm:gap-1.5 max-sm:px-1 max-lg:pointer-coarse:min-h-11',
                            isActive ? 'bg-gray-100 text-gray-900 dark:bg-white/10 dark:text-white' : 'text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-200',
                        )}
                        onClick={() => openTab(name)}
                    >
                        {isOnItsWay ? <Loader className="size-4 shrink-0 max-sm:hidden motion-safe:animate-spin" /> : <PathIcon d={icon} className="size-4 shrink-0 max-sm:hidden" />}
                        {label}
                        <span
                            className={cn(
                                'rounded px-1.5 py-0.5 text-[11px] leading-none font-semibold tabular-nums',
                                isActive ? 'bg-gray-200 text-gray-700 dark:bg-white/10 dark:text-gray-200' : 'bg-gray-100 text-gray-500 dark:bg-white/5 dark:text-gray-400',
                            )}
                        >
                            {count}
                        </span>
                    </button>
                );
            })}
        </nav>
    );
}
