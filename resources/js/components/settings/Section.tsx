import { cn } from 'cn';
import { useId, type ComponentProps, type FormEvent, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';

export const card = 'bg-white dark:bg-gray-900 sm:shadow-sm sm:ring-1 sm:ring-gray-950/5 dark:sm:ring-white/10';

export const flush = 'overflow-hidden max-sm:-mx-4 sm:rounded-xl';

type SectionProps = { heading: string; description?: string; isAside?: boolean; isRoomy?: boolean; isFlush?: boolean; children: ReactNode };

// One group of settings. The account draws it as a card, and the workspace with its name beside the card (`isAside`).
// A phone draws both as a heading over the fields. A list reaches to the edges of its card (`isFlush`).
export function Section({ heading, description, isAside = false, isRoomy = false, isFlush = false, children }: SectionProps) {
    const id = useId();

    return (
        <section aria-labelledby={id} className={isAside ? 'grid items-start gap-x-6 gap-y-4 md:grid-cols-3' : cn(isRoomy ? 'sm:rounded-xl' : 'sm:rounded-lg', card)}>
            <header className={cn('flex flex-col gap-1 max-sm:pb-4', !isAside && (isRoomy ? 'sm:px-6 sm:py-4' : 'sm:px-4 sm:py-2.5'))}>
                <h2 id={id} className="text-base/6 font-semibold text-gray-950 dark:text-white">
                    {heading}
                </h2>
                {description && <p className="text-sm/5 text-muted-foreground">{description}</p>}
            </header>
            <div className={isAside ? cn('min-w-0 md:col-span-2', isFlush ? flush : 'sm:rounded-lg sm:p-4', card) : cn('border-gray-200 sm:border-t dark:border-white/10', isRoomy ? 'sm:p-6' : 'sm:p-4')}>{children}</div>
        </section>
    );
}

type FormProps = { submit: string; isBusy: boolean; isAside?: boolean; onSubmit: () => void; children: ReactNode };

// The fields of a section over the button that saves them.
export function SectionForm({ submit, isBusy, isAside = false, onSubmit, children }: FormProps) {
    const save = (event: FormEvent) => {
        event.preventDefault();

        if (!isBusy) {
            onSubmit();
        }
    };

    return (
        <form className="flex flex-col gap-6" onSubmit={save}>
            {children}
            <SectionButton type="submit" disabled={isBusy} className={isAside ? 'sm:self-end' : undefined}>
                {submit}
            </SectionButton>
        </form>
    );
}

const danger = 'bg-danger-600 text-white hover:bg-danger-500 focus-visible:border-danger-600 focus-visible:ring-danger-600/40 dark:bg-danger-600 dark:hover:bg-danger-500';

// Fills the line on a phone, unless it `isSmall`.
export const SectionButton = ({ isDanger = false, isSmall = false, className, ...props }: ComponentProps<typeof Button> & { isDanger?: boolean; isSmall?: boolean }) => (
    <Button
        focusableWhenDisabled
        className={cn('self-start', isSmall ? 'max-sm:h-11' : 'max-sm:h-12 max-sm:w-full max-sm:rounded-xl max-sm:text-base', isDanger && danger, className)}
        {...props}
    />
);
