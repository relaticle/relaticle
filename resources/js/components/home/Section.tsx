import { useId, type ComponentType, type ReactNode } from 'react';

type Props = { icon: ComponentType<{ className?: string }>; heading: string; count?: number; tools?: ReactNode; className?: string; children: ReactNode };

export const block = 'overflow-hidden rounded-xl border border-(--surface-block-border) bg-(--surface-block-bg)';
export const quietLink =
    'rounded-sm text-xs text-gray-500 outline-none transition hover:text-gray-900 focus-visible:ring-2 focus-visible:ring-ring max-sm:min-h-11 max-sm:text-sm dark:text-gray-400 dark:hover:text-white';

export function Section({ icon: Icon, heading, count, tools, className, children }: Props) {
    const id = useId();

    return (
        <section aria-labelledby={id} className={className}>
            <div className="mb-3 flex min-h-6 items-center justify-between gap-3 max-sm:mb-1 max-sm:min-h-11">
                <h2 className="flex items-center gap-2 text-xs font-medium tracking-wider text-gray-500 uppercase max-sm:text-sm max-sm:tracking-normal max-sm:normal-case dark:text-gray-400">
                    <Icon className="size-4 shrink-0 text-gray-400 max-sm:hidden dark:text-gray-500" />
                    <span id={id}>{heading}</span>
                    {count !== undefined && <span className="text-gray-500 tabular-nums dark:text-gray-400">{count}</span>}
                </h2>
                {tools}
            </div>
            {children}
        </section>
    );
}

// Stands where the rows would be.
export function Placeholder({ title, text, children, ...box }: { title: string; text: string; children?: ReactNode; 'aria-busy'?: boolean; 'aria-live'?: 'polite' }) {
    return (
        <div className="rounded-xl border border-dashed border-(--surface-block-border) px-6 py-10 text-center max-sm:py-5" {...box}>
            <p className="text-sm font-medium text-gray-900 dark:text-white">{title}</p>
            <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">{text}</p>
            {children}
        </div>
    );
}
