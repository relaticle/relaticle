import type { BaseUIEvent } from '@base-ui/react/types';
import { Check, EllipsisVertical, Search } from 'lucide-react';
import { useEffect, useRef, type AriaRole, type ComponentProps, type KeyboardEvent, type ReactNode, type Ref } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { PopoverContent } from '@/components/ui/popover';
import { avoidsSearchFocus, isDrawn } from '../lib/screen';
import { IconMenu } from './IconMenu';
import { SheetBar, SheetInMenu } from './SheetBar';

const FIELD = 'input:not([type=hidden]), select';
const CHOSEN = '[aria-selected=true], [aria-checked=true]';

type Change = { onOpen?: () => void; onClose: () => void; onBack?: () => void };

// Escape steps back in a panel that another one opened.
export const whenChanged =
    ({ onOpen, onClose, onBack }: Change) =>
    (isOpen: boolean, { reason }: { reason: string }) => {
        if (isOpen) {
            onOpen?.();
        } else if (reason === 'escape-key' && onBack) {
            onBack();
        } else {
            onClose();
        }
    };

type PanelProps = Pick<ComponentProps<typeof PopoverContent>, 'align' | 'side' | 'sideOffset' | 'anchor' | 'className' | 'initialFocus'> & {
    title: string;
    label?: string;
    role?: AriaRole;
    onClose: () => void;
    onBack?: () => void;
    // Names what the panel shows now, so a step inside it takes the focus along.
    step?: string;
    children: ReactNode;
};

// A list or a small form that opens from its button: beside it on a wide screen, as a bottom sheet on a phone.
export function Panel({ title, label, role = 'dialog', onClose, onBack, step, className, children, ...place }: PanelProps) {
    const root = useRef<HTMLDivElement>(null);
    const shown = useRef(step);
    const firstStop = () => {
        const field = avoidsSearchFocus() ? null : root.current?.querySelector<HTMLElement>(FIELD);

        return field ?? root.current?.querySelector<HTMLElement>(CHOSEN) ?? root.current?.querySelector<HTMLElement>('[data-panel-item]:not(:disabled)') ?? true;
    };

    useEffect(() => {
        const stop = shown.current !== step && firstStop();

        shown.current = step;

        if (stop instanceof HTMLElement) {
            stop.focus();
        }
    }, [step]);

    return (
        <PopoverContent
            ref={root}
            role={role}
            aria-label={label ?? title}
            align="start"
            sideOffset={8}
            initialFocus={firstStop}
            className={cn('max-h-[min(var(--available-height),var(--spacing-menu-max))] w-auto min-w-52 gap-0 overflow-y-auto rounded-menu p-1', className)}
            onKeyDown={moveWithArrows}
            {...place}
        >
            <SheetInMenu value={role === 'menu'}>
                <SheetBar title={title} onClose={onClose} onBack={onBack} className="-mx-1 -mt-1 mb-1" />
            </SheetInMenu>
            {children}
        </PopoverContent>
    );
}

const moveWithArrows = (event: KeyboardEvent<HTMLElement>) => {
    const focused = document.activeElement;
    const isTyping = focused instanceof HTMLInputElement;

    if (event.defaultPrevented || focused instanceof HTMLSelectElement || !['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key) || (isTyping && (focused.type !== 'search' || ['Home', 'End'].includes(event.key)))) {
        return;
    }

    const stops = [...event.currentTarget.querySelectorAll<HTMLElement>('input[type=search], [data-panel-item]')].filter((stop) => isDrawn(stop) && !stop.matches(':disabled'));
    const at = stops.indexOf(focused as HTMLElement);
    const next = { ArrowDown: at + 1, ArrowUp: at < 0 ? stops.length - 1 : at - 1, Home: 0, End: stops.length - 1 }[event.key] ?? 0;

    event.preventDefault();
    event.stopPropagation();
    stops[(next + stops.length) % stops.length]?.focus();
};

// The menu at the end of a row.
export function RowOptions(props: Omit<ComponentProps<typeof IconMenu>, 'trigger' | 'modal'>) {
    return (
        <IconMenu
            {...props}
            modal={false}
            trigger={
                <Button
                    variant="ghost"
                    size="icon-xs"
                    data-panel-item=""
                    data-row-menu=""
                    className="text-gray-400 group-hover/column:text-gray-700 focus-visible:text-gray-700 aria-expanded:text-gray-700 max-sm:size-11 dark:text-gray-500 dark:group-hover/column:text-gray-200 dark:focus-visible:text-gray-200 dark:aria-expanded:text-gray-200"
                    onKeyDown={stepOverMenu}
                >
                    <EllipsisVertical className="size-menu-icon" />
                </Button>
            }
        />
    );
}

// A menu button opens its menu on an arrow key. Inside a panel the arrows step through the rows.
const stepOverMenu = (event: BaseUIEvent<KeyboardEvent<HTMLElement>>) => {
    if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
        event.preventBaseUIHandler();
    }
};

export const itemLook =
    'flex h-menu-row w-full shrink-0 justify-start gap-2 rounded-menu-item border-0 px-2 font-normal focus-visible:bg-muted focus-visible:ring-0 active:translate-y-0! max-sm:h-12 max-sm:gap-3 max-sm:px-3 max-sm:text-base [&_svg:not([class*=text-])]:text-gray-400 dark:[&_svg:not([class*=text-])]:text-gray-500';

// The softer text of a row that leads somewhere or runs an action.
export const actionText = 'text-gray-700 hover:text-gray-700 dark:text-gray-200 dark:hover:text-gray-200';

export function PanelItem({ isChosen, className, children, ...props }: ComponentProps<'button'> & { isChosen?: boolean }) {
    return (
        <Button variant="ghost" tabIndex={0} data-panel-item="" className={cn(itemLook, className)} {...props}>
            {children}
            {isChosen && <Check className="ml-auto text-primary-600 dark:text-primary-400" />}
        </Button>
    );
}

type SearchProps = Omit<ComponentProps<'input'>, 'onChange'> & { label: string; onSearch: (query: string) => void; onEnter?: () => void; before?: ReactNode; ref?: Ref<HTMLInputElement> };

export function PanelSearch({ label, onSearch, onEnter, before, className, ...props }: SearchProps) {
    return (
        <label className={cn('-mx-1 -mt-1 mb-1 flex h-10 tablet:h-11 shrink-0 items-center gap-2 border-b border-(--border-subtle) px-3 text-muted-foreground', className)}>
            {before ?? <Search className="size-menu-icon shrink-0" />}
            <input
                type="search"
                autoComplete="off"
                placeholder={label}
                aria-label={label}
                className="min-w-0 flex-1 border-0 bg-transparent p-0 text-base text-foreground shadow-none ring-0 outline-none placeholder:text-gray-400 focus:ring-0 focus:outline-none sm:text-sm dark:placeholder:text-gray-500 [&::-webkit-search-cancel-button]:hidden"
                onChange={(event) => onSearch(event.target.value)}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();

                        // A held key would pick one row after another.
                        if (!event.repeat) {
                            onEnter?.();
                        }
                    }
                }}
                {...props}
            />
        </label>
    );
}

export const PanelNote = ({ className, ...props }: ComponentProps<'p'>) => <p className={cn('px-2 py-1.5 text-sm text-muted-foreground', className)} {...props} />;

export const PanelRule = ({ className }: { className?: string }) => <div aria-hidden="true" className={cn('-mx-1 my-1 h-px shrink-0 bg-(--border-subtle)', className)} />;
