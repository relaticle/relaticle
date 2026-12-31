import type { ComponentProps, ReactNode } from 'react';
import { cn } from 'cn';
import { Checkbox } from '@/components/ui/checkbox';

// `children` stand at the end of the line and `below` under it.
type Props = Omit<ComponentProps<'li'>, 'title'> & { before?: ReactNode; title: ReactNode; lines: ReactNode[]; isTicked?: boolean; below?: ReactNode; children?: ReactNode };

// The part of a row that opens it reaches over the whole row. What has its own use there stands above it.
export const rowTitleLook = 'block w-full truncate text-left text-base/6 font-medium outline-none after:absolute after:inset-0 focus-visible:after:ring-2 focus-visible:after:ring-ring focus-visible:after:ring-inset';

// A record in a list on a phone: its title over two short values, with the rest at the end of the line.
export function PhoneRow({ before, title, lines: [first, second], isTicked, below, className, children, ...props }: Props) {
    return (
        <li className={cn('relative flex min-h-16 items-stretch pl-4 active:bg-muted', isTicked && 'bg-gray-50 inset-shadow-[2px_0_0_0_var(--color-primary-600)] dark:bg-white/5', className)} {...props}>
            {before}
            <div className="flex min-w-0 flex-1 flex-col border-b">
                <div className="flex flex-1 items-center">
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
                {below}
            </div>
        </li>
    );
}

export const PhoneTick = ({ label, isTicked, onTick }: { label: string; isTicked: boolean; onTick: () => void }) => <Checkbox checked={isTicked} aria-label={label} className="z-1 mr-4.5 ml-1 size-5.5 self-center" onCheckedChange={onTick} />;
