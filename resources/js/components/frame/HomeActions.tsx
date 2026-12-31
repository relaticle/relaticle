import { usePage } from '@inertiajs/react';
import { Inbox as InboxIcon, Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import type { Inbox } from '../../lib/inbox';
import { useStrings } from '../../lib/strings';
import type { HomePage } from '../home/types';
import { barButton } from '../PageHeading';
import { PathIcon } from '../PathIcon';
import { SheetBar } from '../SheetBar';
import { FrameLink } from './FrameLink';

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
            <CreateMenu />
        </div>
    );
}

function CreateMenu() {
    const t = useStrings();
    const { creatable } = usePage<HomePage>().props;
    const [isOpen, setIsOpen] = useState(false);
    const label = t('phone.create');

    if (creatable.length === 0) {
        return null;
    }

    return (
        <DropdownMenu open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger render={<Button variant="ghost" aria-label={label} className={barButton} />}>
                <Plus />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" aria-label={label} heading={<SheetBar title={label} onClose={() => setIsOpen(false)} />}>
                {creatable.map(({ label: entity, icon, url }) => (
                    <DropdownMenuItem key={url} render={<FrameLink href={url} />}>
                        <PathIcon d={icon} />
                        {entity}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
