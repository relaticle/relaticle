import { cn } from 'cn';
import { useId, type ComponentProps, type FormEvent, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';

const card = 'bg-white dark:bg-gray-900 sm:shadow-sm sm:ring-1 sm:ring-gray-950/5 dark:sm:ring-white/10';

type SectionProps = { heading: string; description?: string; isAside?: boolean; children: ReactNode };

// One group of settings. The account draws it as a card, and the workspace with its name beside the card (`isAside`).
// A phone draws both as a heading over the fields.
export function Section({ heading, description, isAside = false, children }: SectionProps) {
    const id = useId();

    return (
        <section aria-labelledby={id} className={isAside ? 'grid items-start gap-x-6 gap-y-4 md:grid-cols-3' : cn('sm:rounded-xl', card)}>
            <header className={cn('flex flex-col gap-1 max-sm:pb-4', !isAside && 'sm:px-6 sm:py-4')}>
                <h2 id={id} className="text-base/6 font-semibold text-gray-950 dark:text-white">
                    {heading}
                </h2>
                {description && <p className="text-sm/5 text-muted-foreground">{description}</p>}
            </header>
            <div className={isAside ? cn('min-w-0 sm:rounded-lg sm:p-4 md:col-span-2', card) : 'border-gray-200 sm:border-t sm:p-6 dark:border-white/10'}>{children}</div>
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

// Fills the line on a phone.
export const SectionButton = ({ className, ...props }: ComponentProps<typeof Button>) => (
    <Button focusableWhenDisabled className={cn('self-start max-sm:h-12 max-sm:w-full max-sm:rounded-xl max-sm:text-base max-lg:pointer-coarse:h-11', className)} {...props} />
);
