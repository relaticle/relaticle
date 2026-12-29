import type { ComponentProps, ReactNode } from 'react';
import { cn } from 'cn';

type Props = Omit<ComponentProps<'li'>, 'title'> & { before?: ReactNode; title: ReactNode; lines: string[]; children?: ReactNode };

// The part of a row that opens it reaches over the whole row. What has its own use there stands above it.
export const rowTitleLook = 'block w-full truncate text-left text-base/6 font-medium outline-none after:absolute after:inset-0 focus-visible:after:ring-2 focus-visible:after:ring-ring focus-visible:after:ring-inset';

// A record in a list on a phone: its title over two short values, with the rest at the end of the line.
export function PhoneRow({ before, title, lines: [first, second], className, children, ...props }: Props) {
    return (
        <li className={cn('relative flex min-h-16 items-stretch pl-4 active:bg-muted', className)} {...props}>
            {before}
            <div className="flex min-w-0 flex-1 items-center border-b">
                <div className="min-w-0 flex-1 py-2.5">
                    {title}
                    {first && (
                        <div className="flex text-sm/5 text-muted-foreground">
                            <span className={cn('truncate', second && 'max-w-3/5 shrink-0')}>{first}</span>
                            {second && (
                                <span className="min-w-0 truncate">
                                    <span className="mx-1.5">·</span>
                                    {second}
                                </span>
                            )}
                        </div>
                    )}
                </div>
                {children}
            </div>
        </li>
    );
}
