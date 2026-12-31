import { cn } from 'cn';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { useStrings } from '../../lib/strings';
import type { Selection } from './useSelection';

type Props = { selection: Selection; total: number; onSelectAll: () => void; className?: string; children: ReactNode };

// How many rows are ticked and what can be done with them.
export function SelectionStrip({ selection, total, onSelectAll, className, children }: Props) {
    const t = useStrings();
    const count = selection.ids.length;

    if (count === 0) {
        return null;
    }

    return (
        <div className={cn('flex items-center gap-x-3 border-y bg-muted px-6 py-1.5 text-sm max-sm:flex-wrap max-sm:px-4', className)}>
            <span role="status">{t('bulk_bar.selected_count', { count })}</span>
            {count < total && (
                <Button variant="link" size="sm" className="px-0 max-sm:h-11" onClick={onSelectAll}>
                    {t('ui.select_all', { count: total })}
                </Button>
            )}
            <Button variant="link" size="sm" className="px-0 text-muted-foreground max-sm:h-11 dark:text-muted-foreground" onClick={selection.clear}>
                {t('ui.deselect_all')}
            </Button>
            <span className="flex-1" />
            {children}
        </div>
    );
}
