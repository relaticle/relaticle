import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useStrings } from '../../lib/strings';
import { barButton } from '../PageHeading';
import { PathIcon } from '../PathIcon';
import { SheetBar } from '../SheetBar';
import { FrameLink } from './FrameLink';

export type Creatable = { label: string; icon: string; url: string };

export function CreateMenu({ items }: { items: Creatable[] }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const label = t('phone.create');

    if (items.length === 0) {
        return null;
    }

    return (
        <DropdownMenu open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger render={<Button variant="ghost" aria-label={label} className={barButton} />}>
                <Plus />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" aria-label={label} heading={<SheetBar title={label} onClose={() => setIsOpen(false)} />}>
                {items.map(({ label: entity, icon, url }) => (
                    <DropdownMenuItem key={url} render={<FrameLink href={url} />}>
                        <PathIcon d={icon} />
                        {entity}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
