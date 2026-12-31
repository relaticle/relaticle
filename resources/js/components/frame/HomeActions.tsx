import { usePage } from '@inertiajs/react';
import { Inbox as InboxIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { Inbox } from '../../lib/inbox';
import { useStrings } from '../../lib/strings';
import type { HomePage } from '../home/types';
import { barButton } from '../PageHeading';
import { CreateMenu } from './CreateMenu';

const MOST_SHOWN = 99;

export function HomeActions({ inbox }: { inbox: Inbox }) {
    const t = useStrings();

    return (
        <div className="flex items-center sm:hidden">
            <Button variant="ghost" data-inbox-trigger="" aria-label={t('phone.inbox')} aria-haspopup="dialog" aria-expanded={inbox.isOpen} className={barButton} onClick={inbox.open}>
                <InboxIcon />
                {inbox.count > 0 && (
                    <span className="absolute top-0.5 right-0.5 min-w-4.5 rounded-full bg-primary-600 px-1 text-center text-[0.6875rem]/[1.125rem] font-semibold text-white tabular-nums">
                        {inbox.count > MOST_SHOWN ? `${MOST_SHOWN}+` : inbox.count}
                    </span>
                )}
            </Button>
            <CreateMenu items={usePage<HomePage>().props.creatable} />
        </div>
    );
}
