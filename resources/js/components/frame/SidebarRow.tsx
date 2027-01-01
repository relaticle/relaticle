import { cn } from 'cn';
import { Ellipsis } from 'lucide-react';
import type { ComponentProps, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Hint } from '@/components/ui/tooltip';

const look = {
    row: 'flex h-8 w-full items-center gap-3 overflow-hidden rounded-lg px-2 text-start text-sm font-medium whitespace-nowrap text-gray-700 outline-none transition-colors duration-75 group-hover/row:bg-(--surface-sidebar-hover-bg) group-hover/row:text-gray-950 focus-visible:bg-(--surface-sidebar-hover-bg) focus-visible:text-gray-950 group-has-[[aria-haspopup][aria-expanded=true]]/row:bg-(--surface-sidebar-hover-bg) group-has-[[aria-haspopup][aria-expanded=true]]/row:text-gray-950 aria-[current=page]:bg-(--surface-sidebar-active-bg)! aria-[current=page]:text-gray-950 max-lg:pointer-coarse:h-11 in-data-inline:h-13 in-data-inline:pl-0 in-data-inline:text-base in-data-inline:font-normal in-data-inline:text-gray-950 dark:text-gray-300 dark:in-data-inline:text-white dark:group-hover/row:text-white dark:group-has-[[aria-haspopup][aria-expanded=true]]/row:text-white dark:focus-visible:text-white dark:aria-[current=page]:text-white',
    icon: 'flex size-4 shrink-0 text-gray-500 group-hover/row:text-gray-700 group-has-[[aria-haspopup][aria-expanded=true]]/row:text-gray-700 group-has-[[aria-current=page]]/row:text-gray-950! dark:text-gray-400 dark:group-hover/row:text-gray-200 dark:group-has-[[aria-haspopup][aria-expanded=true]]/row:text-gray-200 dark:group-has-[[aria-current=page]]/row:text-white! [&>svg]:size-4 in-data-inline:size-5 in-data-inline:[&>svg]:size-5',
    quiet: 'font-normal text-gray-600 dark:text-gray-400',
    quietIcon: 'text-gray-400 dark:text-gray-500',
};

type Props = {
    icon: ReactNode;
    label: string;
    // What the rail says of the row, where only its icon is left.
    name?: string;
    href?: string;
    isActive?: boolean;
    isRail?: boolean;
    isQuiet?: boolean;
    className?: string;
    end?: ReactNode;
    menu?: ReactNode;
    onClick?: () => void;
} & Pick<ComponentProps<'button'>, 'aria-expanded' | 'aria-controls' | 'aria-label'>;

export function SidebarRow({ icon, label, name = label, href, isActive = false, isRail = false, isQuiet = false, className, end, menu, onClick, ...aria }: Props) {
    const content = (
        <>
            <span className={cn(look.icon, isQuiet && !isActive && look.quietIcon)}>{icon}</span>
            <span title={isRail ? undefined : label} className={cn('min-w-0 flex-1 truncate transition-opacity duration-75', isRail ? 'opacity-0' : 'delay-90 duration-110')}>
                {label}
            </span>
            {!isRail && end}
        </>
    );
    const shared = { onClick, 'aria-label': isRail ? name : undefined, ...aria, className: cn(look.row, isQuiet && !isActive && look.quiet, Boolean(menu) && !isRail && 'pr-8 max-lg:pointer-coarse:pr-13', className) };

    return (
        <div className="group/row relative">
            <Hint text={isRail && name}>
                {href === undefined ? (
                    <button type="button" {...shared}>
                        {content}
                    </button>
                ) : (
                    <a href={href} draggable={false} aria-current={isActive ? 'page' : undefined} {...shared}>
                        {content}
                    </a>
                )}
            </Hint>
            {!isRail && menu}
        </div>
    );
}

export const RowMenuButton = ({ label, ...props }: ComponentProps<typeof Button> & { label: string }) => (
    <Button
        variant="ghost"
        aria-label={label}
        title={label}
        className="absolute inset-y-0 right-1 my-auto size-6 rounded-md p-0 text-gray-500 opacity-0 group-hover/row:opacity-100 hover:bg-gray-200/70 hover:text-gray-700 focus-visible:opacity-100 aria-expanded:bg-gray-200/70 aria-expanded:text-gray-700 aria-expanded:opacity-100 pointer-coarse:opacity-100 max-lg:pointer-coarse:size-11 in-data-inline:-right-3 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-200 dark:aria-expanded:bg-white/10 dark:aria-expanded:text-gray-200"
        {...props}
    >
        <Ellipsis />
    </Button>
);
