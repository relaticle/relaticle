import { useId, type ReactNode } from 'react';

type Props = { heading: string; description?: string; action?: ReactNode; children: ReactNode };

// One group of email settings, without a card of its own because its rows are cards already.
export function Part({ heading, description, action, children }: Props) {
    const id = useId();

    return (
        <section aria-labelledby={id} className="flex flex-col gap-3 max-sm:gap-4">
            <header className="flex flex-wrap items-center gap-x-6 gap-y-3">
                <div className="flex min-w-0 flex-1 basis-80 flex-col gap-1">
                    <h2 id={id} className="text-base/6 font-semibold text-gray-950 dark:text-white">
                        {heading}
                    </h2>
                    {description && <p className="text-sm/5 text-muted-foreground">{description}</p>}
                </div>
                {action}
            </header>
            {children}
        </section>
    );
}

// Stands where the first entry will be.
export const Nothing = ({ heading, text, children }: { heading: string; text: string; children: ReactNode }) => (
    <div className="rounded-xl border border-dashed border-gray-300 px-6 py-10 text-center dark:border-white/20">
        <p className="text-sm font-medium text-gray-950 dark:text-white">{heading}</p>
        <p className="mx-auto mt-1 max-w-sm text-sm text-muted-foreground">{text}</p>
        <div className="mt-4 flex justify-center">{children}</div>
    </div>
);
