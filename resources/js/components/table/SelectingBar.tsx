import { Button } from '@/components/ui/button';
import { useStrings } from '../../lib/strings';
import { TopbarSlot } from '../PageHeading';
import type { Selection } from './useSelection';

// The top bar of a phone while rows are being ticked.
export function SelectingBar({ selection, title }: { selection: Selection; title: string }) {
    const t = useStrings();
    const look = 'h-11 px-2 text-base text-primary-600 hover:bg-transparent hover:text-primary-600 dark:text-primary-400';

    return (
        <TopbarSlot>
            <div className="-mx-2 flex w-[calc(100%+1rem)] items-center justify-between gap-2">
                <Button variant="ghost" className={look} onClick={selection.stopOnPhone}>
                    {t('phone.cancel')}
                </Button>
                <span aria-live="polite">{title}</span>
                <Button variant="ghost" className={look} onClick={selection.togglePage}>
                    {t('phone.select_page')}
                </Button>
            </div>
        </TopbarSlot>
    );
}
