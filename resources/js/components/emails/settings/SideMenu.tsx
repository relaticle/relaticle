import { cn } from 'cn';
import type { ReactNode } from 'react';
import { PathIcon } from '../../PathIcon';

// The look of a menu beside its page. Where there is no room it lies above the page as a strip.
export const menuLook =
    'flex shrink-0 gap-1 self-start rounded-xl bg-white p-2 shadow-sm ring-1 ring-gray-950/5 max-md:w-fit max-md:max-w-full max-md:overflow-x-auto md:min-w-48 md:flex-col dark:bg-gray-900 dark:ring-white/10';

export const menuItemLook = (isActive: boolean) =>
    cn(
        'flex shrink-0 scroll-mx-2 cursor-pointer items-center gap-2 rounded-lg px-3 py-2 text-start text-sm font-medium whitespace-nowrap outline-none transition duration-75 hover:bg-gray-50 focus-visible:bg-gray-50 max-sm:min-h-11 max-lg:pointer-coarse:min-h-11 dark:hover:bg-white/5 dark:focus-visible:bg-white/5',
        isActive ? 'bg-gray-50 text-primary-700 dark:bg-white/5 dark:text-primary-400' : 'text-gray-500 hover:text-gray-700 focus-visible:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200',
    );

export const MenuIcon = ({ d }: { d: string }) => (
    <PathIcon d={d} className="size-5 shrink-0 text-gray-400 in-aria-[current]:text-primary-700 in-data-active:text-primary-700 dark:text-gray-500 dark:in-aria-[current]:text-primary-400 dark:in-data-active:text-primary-400" />
);

export const BesideMenu = ({ children }: { children: ReactNode }) => <div className="flex min-w-0 flex-1 flex-col gap-6">{children}</div>;
