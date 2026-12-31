import { cn } from 'cn';
import { Funnel, X } from 'lucide-react';
import { useRef, useState, type FormEvent, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import { useStrings } from '../../lib/strings';
import { Panel } from '../Panel';

// A filter the list always has cannot be removed.
export type ActiveFilter = { label: string; remove?: () => void };

const chipLook = 'relative inline-flex min-w-0 items-center gap-1 rounded-md bg-primary-50 px-2 text-xs/6 font-medium text-primary-700 ring-1 ring-primary-600/10 ring-inset dark:bg-primary-400/10 dark:text-primary-300 dark:ring-primary-400/30';
const removableLook = 'touch-target outline-none hover:bg-primary-100 focus-visible:ring-2 focus-visible:ring-ring max-sm:after:absolute max-sm:after:-inset-y-2.5 max-sm:after:inset-x-0 dark:hover:bg-primary-400/20';

// What the list is narrowed down to, under its tools.
export function ActiveFilters({ filters, onClear }: { filters: ActiveFilter[]; onClear: () => void }) {
    const t = useStrings();

    if (filters.length === 0) {
        return null;
    }

    return (
        <div className="flex shrink-0 items-start justify-between gap-3 border-b bg-gray-50 px-3 py-1.5 sm:px-6 dark:bg-white/5">
            <div role="group" aria-label={t('filtering.filters.indicator')} className="flex min-w-0 gap-x-3 gap-y-1 max-sm:flex-col">
                <span className="text-sm/6 font-medium whitespace-nowrap">{t('filtering.filters.indicator')}</span>
                <ul className="flex min-w-0 flex-wrap gap-1.5">
                    {filters.map(({ label, remove }) => (
                        <li key={label} className="flex min-w-0">
                            {remove ? (
                                <button type="button" aria-label={`${t('filtering.filters.actions.remove.label')}: ${label}`} className={cn(chipLook, removableLook)} onClick={remove}>
                                    <span className="truncate">{label}</span>
                                    <X className="size-3 shrink-0 opacity-60" />
                                </button>
                            ) : (
                                <span className={chipLook}>
                                    <span className="truncate">{label}</span>
                                </span>
                            )}
                        </li>
                    ))}
                </ul>
            </div>
            {filters.some(({ remove }) => remove) && (
                <Button
                    variant="ghost"
                    size="icon-xs"
                    aria-label={t('filtering.filters.actions.remove_all.label')}
                    title={t('filtering.filters.actions.remove_all.tooltip')}
                    className="text-muted-foreground max-sm:after:absolute max-sm:after:-inset-2.5"
                    onClick={onClear}
                >
                    <X className="size-5" />
                </Button>
            )}
        </div>
    );
}

// The funnel and the form behind it, which is drawn anew each time it opens.
export function FilterMenu({ count, children }: { count: number; children: (close: () => void) => ReactNode }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const form = useRef<HTMLDivElement>(null);
    const close = () => setIsOpen(false);

    return (
        <Popover open={isOpen} onOpenChange={setIsOpen}>
            <PopoverTrigger
                aria-haspopup="dialog"
                aria-label={t('filtering.open')}
                title={t('filtering.open')}
                render={<Button variant="ghost" size="icon" className="relative -mr-1.5 text-muted-foreground max-sm:size-11" />}
            >
                <Funnel className="size-5" />
                <span className={cn(countLook, count === 0 && 'max-sm:hidden')}>{count}</span>
            </PopoverTrigger>
            <Panel
                title={t('filtering.open')}
                label={t('filtering.filters.heading')}
                role="dialog"
                align="end"
                initialFocus={() => form.current?.querySelector<HTMLElement>('[data-filter-fields] :is(button, select)') ?? true}
                className="w-80 max-sm:w-auto sm:max-h-(--available-height)"
                onClose={close}
            >
                <div ref={form}>{children(close)}</div>
            </Panel>
        </Popover>
    );
}

export function FilterForm({ onApply, onReset, children }: { onApply: () => void; onReset: () => void; children: ReactNode }) {
    const t = useStrings();

    const apply = (event: FormEvent) => {
        event.preventDefault();
        onApply();
    };

    return (
        <form className="flex flex-col gap-5 p-6" onSubmit={apply}>
            <div className="flex items-center justify-between max-sm:justify-end">
                <h2 className="text-base font-semibold max-sm:sr-only">{t('filtering.filters.heading')}</h2>
                <Button variant="link" className="h-6 px-0 text-danger-600 max-sm:h-11 dark:text-danger-400" onClick={onReset}>
                    {t('filtering.filters.actions.reset.label')}
                </Button>
            </div>
            <div data-filter-fields="" className="contents">
                {children}
            </div>
            <Button type="submit" className="self-start max-sm:h-11">
                {t('filtering.filters.actions.apply.label')}
            </Button>
        </form>
    );
}

// A filter that always has one value.
export function FilterSelect({ id, label, value, options, onChange }: { id: string; label: string; value: string; options: { id: string; label: string }[]; onChange: (value: string) => void }) {
    return (
        <div className="flex flex-col gap-2">
            <Label htmlFor={id}>{label}</Label>
            <NativeSelect id={id} className="w-full [&>select]:h-9 max-sm:[&>select]:h-12 max-sm:[&>select]:text-base" value={value} onChange={(event) => onChange(event.target.value)}>
                {options.map((option) => (
                    <NativeSelectOption key={option.id} value={option.id}>
                        {option.label}
                    </NativeSelectOption>
                ))}
            </NativeSelect>
        </div>
    );
}

const countLook =
    'absolute -top-1 left-full flex tablet:top-0.5 tablet:left-9.5 h-4 min-w-4 -translate-x-1/2 items-center justify-center rounded-md bg-primary-50 px-0.5 text-xs font-medium text-primary-600 ring-1 ring-primary-600/10 dark:bg-gray-900 dark:text-primary-400 dark:ring-primary-400/30';
