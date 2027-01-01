import type { Combobox as ComboboxPrimitive } from '@base-ui/react/combobox';
import type { BaseUIEvent } from '@base-ui/react/types';
import { ChevronLeft, ChevronRight, X } from 'lucide-react';
import { useLayoutEffect, useRef, useState, type ComponentProps, type KeyboardEvent, type ReactNode } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Combobox, ComboboxCollection, ComboboxContent, ComboboxEmpty, ComboboxGroup, ComboboxInput, ComboboxItem, ComboboxLabel, ComboboxList, ComboboxTrigger } from '@/components/ui/combobox';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';
import { SheetBar } from '../SheetBar';
import { RecordChip } from '../table/RecordChip';
import type { FormOption } from './types';

export const controlSize = 'h-9 text-sm max-sm:h-12 max-sm:text-base';
const triggerLook = 'w-full border-input text-foreground justify-between bg-transparent px-2.5 font-normal aria-expanded:bg-transparent hover:bg-transparent dark:bg-input/30';

type Props = {
    id: string;
    label: string;
    // For a picker without a visible label.
    name?: string;
    options: FormOption[];
    chosen: FormOption[];
    placeholder: string;
    searchLabel: string;
    isMultiple?: boolean;
    // The order of the chosen options is kept, so the member may change it.
    isOrdered?: boolean;
    // The chips that do not fit on one line wait behind a count.
    isOneLine?: boolean;
    canClear?: boolean;
    disabled?: boolean;
    invalid?: boolean;
    describedBy?: string;
    empty?: string;
    className?: string;
    trigger?: ReactNode;
    onChange: (chosen: FormOption[]) => void;
    onOpen?: () => void;
    // Given when the server does the searching. The list then shows the options as they come.
    onSearch?: (query: string) => void;
    // The options shown still answer the words before these, so Enter takes only one that has the new words.
    isSearching?: boolean;
};

export function Picker({ id, label, name, options, chosen, placeholder, searchLabel, isMultiple = false, isOrdered = false, isOneLine = false, canClear = true, disabled, invalid, describedBy, empty, className, trigger, onChange, onOpen, onSearch, isSearching = false }: Props) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const field = useRef<HTMLDivElement>(null);
    const searchBox = useRef<HTMLInputElement>(null);
    const highlighted = useRef<FormOption>(undefined);
    // A chosen option shows as a chip, so the list offers the rest.
    const offered = isMultiple ? options.filter((option) => !chosen.some(({ id }) => id === option.id)) : options;
    const groups = [...new Set(offered.map((option) => option.group))];
    const isGrouped = groups.length > 1 || groups[0] !== undefined;
    const items = isGrouped ? groups.map((group) => ({ value: group ?? '', items: offered.filter((option) => option.group === group) })) : offered;
    const shared = {
        items,
        open: isOpen,
        disabled,
        autoHighlight: true,
        filter: onSearch ? null : undefined,
        isItemEqualToValue: (option: FormOption, other: FormOption) => option.id === other.id,
        itemToStringLabel: (option: FormOption) => option.label,
        itemToStringValue: (option: FormOption) => option.id,
        onInputValueChange: onSearch,
        onItemHighlighted: (option: FormOption | undefined) => {
            highlighted.current = option;
        },
        onOpenChange: (open: boolean, details: ComboboxPrimitive.Root.ChangeEventDetails) => {
            // A chip changes what is chosen, so a press on one leaves the list open.
            if (details.reason === 'outside-press' && field.current?.contains(details.event.target as Node)) {
                details.cancel();

                return;
            }

            setIsOpen(open);

            if (open) {
                onOpen?.();
            }
        },
    };

    const hasChips = isMultiple && chosen.length > 0 && !trigger;

    const focusField = () => {
        requestAnimationFrame(() => (searchBox.current ?? document.getElementById(id))?.focus({ preventScroll: true }));
    };

    const typed = (event: BaseUIEvent<KeyboardEvent<HTMLInputElement>>) => {
        const text = event.currentTarget.value.trim().toLowerCase();

        if (isSearching && event.key === 'Enter' && !(text && highlighted.current?.label.toLowerCase().includes(text))) {
            event.preventBaseUIHandler();
            event.preventDefault();
        } else if (hasChips && event.key === 'Backspace' && !event.repeat && event.currentTarget.value === '') {
            onChange(chosen.slice(0, -1));
        }
    };

    const content = (
        <>
            <div ref={field} className={cn('relative grid', className)} onMouseDown={(event) => isOpen && event.preventDefault()}>
                <ComboboxTrigger
                    id={id}
                    aria-invalid={invalid || undefined}
                    aria-describedby={describedBy}
                    aria-label={name}
                    aria-labelledby={name ? undefined : `${id}-label ${id}`}
                    render={<Button variant="outline" className={cn(controlSize, triggerLook, 'h-auto min-h-9 min-w-0 py-1 [grid-area:1/1] max-sm:h-auto max-sm:min-h-12', hasChips && 'justify-end')} />}
                >
                    {trigger ?? <Chosen options={chosen} isMultiple={isMultiple} placeholder={placeholder} className={canClear ? 'mr-6 max-sm:mr-10' : ''} />}
                </ComboboxTrigger>
                {hasChips && <Chips id={id} options={chosen} isOrdered={isOrdered} isOneLine={isOneLine} disabled={disabled} className={canClear ? 'mr-15 max-sm:mr-18' : 'mr-9'} onChange={onChange} onFocusField={focusField} />}
                {canClear && chosen.length > 0 && !disabled && (
                    <ClearButton
                        onClear={() => {
                            onChange([]);
                            focusField();
                        }}
                    />
                )}
            </div>
            <ComboboxContent aria-label={label}>
                <SheetBar title={label} onClose={() => setIsOpen(false)} />
                <ComboboxInput ref={searchBox} showTrigger={false} placeholder={searchLabel} aria-label={searchLabel} className="max-sm:h-12! max-sm:[&_input]:text-base" onKeyDown={typed} />
                <ComboboxEmpty>{empty ?? t(options.length > offered.length && offered.length === 0 ? 'form.all_chosen' : 'form.no_results')}</ComboboxEmpty>
                <ComboboxList aria-label={label} className="max-sm:max-h-[60dvh]">
                    {isGrouped
                        ? (group: { value: string; items: FormOption[] }) => (
                              <ComboboxGroup key={group.value} items={group.items}>
                                  <ComboboxLabel>{group.value}</ComboboxLabel>
                                  <ComboboxCollection>{optionRow}</ComboboxCollection>
                              </ComboboxGroup>
                          )
                        : optionRow}
                </ComboboxList>
            </ComboboxContent>
        </>
    );

    return isMultiple ? (
        <Combobox<FormOption, true> {...shared} multiple value={chosen} onValueChange={onChange}>
            {content}
        </Combobox>
    ) : (
        <Combobox<FormOption> {...shared} value={chosen[0] ?? null} onValueChange={(option) => onChange(option ? [option] : [])}>
            {content}
        </Combobox>
    );
}

const optionRow = (option: FormOption) => (
    <ComboboxItem key={option.id} value={option} className="max-sm:min-h-12 max-sm:px-4 max-sm:text-base">
        <OptionLabel option={option} />
        {option.hint && <span className="ml-auto max-w-1/2 truncate text-muted-foreground">{option.hint}</span>}
    </ComboboxItem>
);

type ChosenProps = { options: FormOption[]; isMultiple: boolean; placeholder: string; className: string };

function Chosen({ options, isMultiple, placeholder, className }: ChosenProps) {
    if (options.length === 0) {
        return <span className="truncate text-muted-foreground">{placeholder}</span>;
    }

    if (isMultiple) {
        return <span className="sr-only">{options.map(({ label }) => label).join(', ')}</span>;
    }

    return (
        <span className={cn('flex min-w-0 flex-1 items-center', className)}>
            <OptionLabel option={options[0]!} />
        </span>
    );
}

type ChipsProps = { id: string; options: FormOption[]; isOrdered: boolean; isOneLine: boolean; disabled?: boolean; className: string; onChange: (options: FormOption[]) => void; onFocusField: () => void };

// A chip holds a link and buttons of its own, so the chips lie over the trigger and let every other click through.
function Chips({ id, options, isOrdered, isOneLine, disabled, className, onChange, onFocusField }: ChipsProps) {
    const t = useStrings();
    const list = useRef<HTMLUListElement>(null);
    const [fitting, setFitting] = useState(options.length);
    const [isWhole, setIsWhole] = useState(!isOneLine);
    const hidden = isWhole ? 0 : Math.max(0, options.length - fitting);

    useLayoutEffect(() => {
        if (isWhole) {
            return;
        }

        const measure = () => {
            const tops = Array.from(list.current!.children, (chip) => (chip as HTMLElement).offsetTop);

            setFitting(tops.filter((top) => top === tops[0]).length);
        };
        const observer = new ResizeObserver(measure);

        measure();
        observer.observe(list.current!);

        return () => observer.disconnect();
    }, [isWhole, options]);

    const showAll = () => {
        setIsWhole(true);
        onFocusField();
    };

    const move = (index: number, by: 1 | -1) => {
        setIsWhole(true);
        onChange(options.with(index, options[index + by]!).with(index + by, options[index]!));
        focusSoon(`#${CSS.escape(moveId(options[index]!, by))}`);
    };

    const moveId = (option: FormOption, by: 1 | -1) => `${id}-${option.id}-${by === 1 ? 'later' : 'earlier'}`;

    const remove = ({ id: gone }: FormOption) => {
        onChange(options.filter((option) => option.id !== gone));
        onFocusField();
    };

    return (
        <div className={cn('pointer-events-none relative flex min-w-0 items-center gap-1 self-center py-1 pl-2.5 [grid-area:1/1]', disabled && 'opacity-50', className)}>
            <ul ref={list} className={cn('flex min-w-0 flex-1 flex-wrap items-center gap-1', !isWhole && 'h-6 overflow-clip [overflow-clip-margin:3px] max-sm:h-9')}>
                {options.map((option, index) => (
                    <li key={option.id} className={cn('flex min-h-6 min-w-0 max-w-full items-center rounded-md bg-muted pl-1.5 text-xs font-medium max-sm:min-h-9 max-sm:text-sm max-sm:font-normal', disabled && 'pr-1.5', !isWhole && index >= fitting && 'invisible')}>
                        {option.url ? (
                            <a href={option.url} target="_blank" rel="noopener" title={option.title ?? option.label} className="pointer-events-auto flex min-w-0 rounded-sm outline-none hover:underline focus-visible:ring-2 focus-visible:ring-ring">
                                <OptionLabel option={option} />
                            </a>
                        ) : (
                            <OptionLabel option={option} />
                        )}
                        {!disabled && (
                            <>
                                {isOrdered && options.length > 1 && (
                                    <>
                                        <ChipButton id={moveId(option, -1)} aria-label={t('form.move_earlier', { record: option.label })} disabled={index === 0} onClick={() => move(index, -1)}>
                                            <ChevronLeft />
                                        </ChipButton>
                                        <ChipButton id={moveId(option, 1)} aria-label={t('form.move_later', { record: option.label })} disabled={index === options.length - 1} onClick={() => move(index, 1)}>
                                            <ChevronRight />
                                        </ChipButton>
                                    </>
                                )}
                                <ChipButton aria-label={t('form.remove', { record: option.label })} onClick={() => remove(option)}>
                                    <X />
                                </ChipButton>
                            </>
                        )}
                    </li>
                ))}
            </ul>
            {!isWhole && options.length > 1 && (
                <span className="flex w-8 shrink-0 justify-end">
                    {hidden > 0 && (
                        <Button variant="ghost" size="xs" aria-label={t('form.show_more', { count: hidden })} className="pointer-events-auto px-1.5 text-muted-foreground tabular-nums max-sm:h-9" onClick={showAll}>
                            +{hidden}
                        </Button>
                    )}
                </span>
            )}
        </div>
    );
}

const ChipButton = (props: ComponentProps<typeof Button>) => <Button variant="ghost" size="icon-xs" focusableWhenDisabled className="pointer-events-auto text-muted-foreground max-sm:size-9" {...props} />;

export function OptionLabel({ option }: { option: FormOption }) {
    if (option.image || option.icon) {
        return <RecordChip name={option.label} image={option.image} icon={option.icon} shape={option.circular ? 'rounded-full' : 'rounded'} />;
    }

    return (
        <span className="flex min-w-0 items-center gap-2">
            {option.color && <span aria-hidden="true" className="size-2 shrink-0 rounded-full" style={{ backgroundColor: option.color }} />}
            {option.glyph && <PathIcon d={option.glyph} className="size-4 shrink-0 text-muted-foreground" />}
            <span className="truncate">{option.label}</span>
        </span>
    );
}

export function ClearButton({ onClear }: { onClear: () => void }) {
    const t = useStrings();

    return (
        <Button variant="ghost" size="icon-xs" aria-label={t('form.clear')} className="absolute inset-y-0 right-8 my-auto text-muted-foreground max-sm:right-7 max-sm:size-11" onClick={onClear}>
            <X />
        </Button>
    );
}
