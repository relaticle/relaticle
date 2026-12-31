import { TriangleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from 'cn';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { useStrings } from '../../lib/strings';
import type { Pages } from './types';

export const cardLook = 'flex flex-col overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900';
// On a phone a card gives up its frame, and what it holds reaches from edge to edge.
export const panelLook = cn(cardLook, 'min-w-0 flex-1 max-sm:-mx-4 max-sm:overflow-visible max-sm:rounded-none max-sm:border-0 max-sm:bg-transparent max-sm:dark:bg-transparent');
export const headLook = 'border-b border-gray-200 bg-gray-50 px-3 py-2 dark:border-gray-700 dark:bg-gray-800/50';
export const capsLook = 'text-[0.6875rem] font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400';
// A row of buttons that a phone pushes sideways.
export const stripLook = 'max-sm:overflow-x-auto max-sm:overscroll-x-contain max-sm:[scrollbar-width:none]';
export const navButton = 'h-9 px-3 max-sm:h-12 max-sm:rounded-xl max-sm:text-base';

// The way back and forward under a step, which a phone keeps above its tab bar.
export function StepNav({ className, children }: { className?: string; children: ReactNode }) {
    return (
        <div
            data-slot="import-nav"
            className={cn(
                'mt-6 flex shrink-0 justify-end gap-3 border-t border-gray-200 pt-4 pb-1 dark:border-gray-700 max-sm:sticky max-sm:bottom-[calc(var(--bottom-nav-height)+env(safe-area-inset-bottom))] max-sm:z-20 max-sm:-mx-4 max-sm:mt-4 max-sm:gap-2 max-sm:bg-white max-sm:px-4 max-sm:py-3 max-sm:[&>*:last-child]:flex-1 max-sm:dark:bg-gray-900',
                className,
            )}
        >
            {children}
        </div>
    );
}

export function StepPages({ pages, onPage }: { pages: Pages; onPage: (page: number) => void }) {
    const t = useStrings();

    if (pages.lastPage <= 1) {
        return null;
    }

    return (
        <nav aria-label={t('ui.pagination')} className={cn(headLook, 'flex shrink-0 items-center justify-between border-t border-b-0 max-sm:bg-transparent max-sm:px-4 max-sm:py-3 max-sm:dark:bg-transparent')}>
            <button type="button" className={pageLook} disabled={pages.page <= 1} onClick={() => onPage(pages.page - 1)}>
                {t('pages.previous')}
            </button>
            <span className="text-xs text-gray-500 max-sm:text-sm dark:text-gray-400">{pages.overview}</span>
            <button type="button" className={pageLook} disabled={pages.page >= pages.lastPage} onClick={() => onPage(pages.page + 1)}>
                {t('pages.next')}
            </button>
        </nav>
    );
}

const pageLook =
    'rounded border border-gray-300 bg-white px-3 py-1 text-xs font-medium text-gray-700 transition-colors outline-none hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50 tablet:min-h-11 tablet:px-4 max-sm:min-h-11 max-sm:rounded-lg max-sm:px-4 max-sm:text-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700';

export function Warning({ text, className }: { text: string; className?: string }) {
    return (
        <Tooltip>
            <TooltipTrigger render={<span role="img" aria-label={text} className={cn('shrink-0 cursor-help', className)} />}>
                <TriangleAlert className="size-4 text-warning-500" />
            </TooltipTrigger>
            <TooltipContent>{text}</TooltipContent>
        </Tooltip>
    );
}
