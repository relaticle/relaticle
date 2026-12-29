import { useState, type ComponentProps, type ReactElement } from 'react';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { SheetBar } from '../SheetBar';

type Props = Omit<ComponentProps<typeof DropdownMenuContent>, 'heading'> & { label: string; trigger: ReactElement };

// A menu that hangs from an icon. On a phone it is a bottom sheet with its name on top.
export function ToolbarMenu({ label, trigger, ...content }: Props) {
    const [isOpen, setIsOpen] = useState(false);

    return (
        <DropdownMenu open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger aria-label={label} title={label} render={trigger} />
            <DropdownMenuContent aria-label={label} heading={<SheetBar title={label} onClose={() => setIsOpen(false)} />} {...content} />
        </DropdownMenu>
    );
}
