import { useRef, useState, type ComponentProps, type ReactElement } from 'react';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useLeaveWith } from '../lib/screen';
import { SheetBar } from './SheetBar';

// `heading` tops the sheet of a phone where the name of the row says more than that of the button.
type Props = Omit<ComponentProps<typeof DropdownMenuContent>, 'heading'> & { label: string; heading?: string; trigger: ReactElement; modal?: boolean };

// A menu that hangs from an icon. On a phone it is a bottom sheet with its name on top.
export function IconMenu({ label, heading = label, trigger, modal, ...content }: Props) {
    const button = useRef<HTMLButtonElement>(null);
    const [isOpen, setIsOpen] = useState(false);

    useLeaveWith(button, isOpen, () => setIsOpen(false));

    return (
        <DropdownMenu modal={modal} open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger ref={button} aria-label={label} title={label} render={trigger} />
            <DropdownMenuContent aria-label={label} heading={<SheetBar title={heading} onClose={() => setIsOpen(false)} />} {...content} />
        </DropdownMenu>
    );
}
