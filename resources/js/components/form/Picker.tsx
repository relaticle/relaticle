import { X } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Combobox, ComboboxCollection, ComboboxContent, ComboboxEmpty, ComboboxGroup, ComboboxInput, ComboboxItem, ComboboxLabel, ComboboxList, ComboboxTrigger } from '@/components/ui/combobox';
import { useStrings } from '../../lib/strings';
import { RecordChip } from '../table/RecordChip';
import type { FormOption } from './types';

export const controlSize = 'h-9 text-sm max-sm:h-12 max-sm:text-base';
const triggerLook = 'w-full border-input justify-between bg-transparent px-2.5 font-normal aria-expanded:bg-transparent hover:bg-transparent dark:bg-input/30';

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
};

export function Picker({ id, label, name, options, chosen, placeholder, searchLabel, isMultiple = false, canClear = true, disabled, invalid, describedBy, empty, className, trigger, onChange, onOpen, onSearch }: Props) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const groups = [...new Set(options.map((option) => option.group))];
    const isGrouped = groups.length > 1 || groups[0] !== undefined;
    const items = isGrouped ? groups.map((group) => ({ value: group ?? '', items: options.filter((option) => option.group === group) })) : options;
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
        onOpenChange: (open: boolean) => {
            setIsOpen(open);

            if (open) {
                onOpen?.();
            }
        },
    };

    const content = (
        <>
            <div className={cn('relative', className)}>
                <ComboboxTrigger
                    id={id}
                    aria-invalid={invalid || undefined}
                    aria-describedby={describedBy}
                    aria-label={name}
                    aria-labelledby={name ? undefined : `${id}-label ${id}`}
                    render={<Button variant="outline" className={cn(controlSize, triggerLook, 'h-auto min-h-9 py-1 max-sm:h-auto max-sm:min-h-12')} />}
                >
                    {trigger ?? <Chosen options={chosen} isMultiple={isMultiple} placeholder={placeholder} className={canClear ? 'mr-6 max-sm:mr-10' : ''} />}
                </ComboboxTrigger>
                {canClear && chosen.length > 0 && !disabled && <ClearButton onClear={() => onChange([])} />}
            </div>
            <ComboboxContent aria-label={label}>
                <PickerBar title={label} onClose={() => setIsOpen(false)} />
                <ComboboxInput showTrigger={false} placeholder={searchLabel} aria-label={searchLabel} className="max-sm:h-12! max-sm:[&_input]:text-base" />
                <ComboboxEmpty>{empty ?? t('form.no_results')}</ComboboxEmpty>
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
    </ComboboxItem>
);

function Chosen({ options, isMultiple, placeholder, className }: { options: FormOption[]; isMultiple: boolean; placeholder: string; className: string }) {
    if (options.length === 0) {
        return <span className="truncate text-muted-foreground">{placeholder}</span>;
    }

    return (
        <span className={cn('flex min-w-0 flex-1 flex-wrap items-center gap-1', className)}>
            {options.map((option) => (
                <span key={option.id} className={cn('flex min-w-0 max-w-full items-center', isMultiple && 'min-h-6 rounded-md bg-muted px-1.5 max-sm:min-h-8')}>
                    <OptionLabel option={option} />
                </span>
            ))}
        </span>
    );
}

export function OptionLabel({ option }: { option: FormOption }) {
    if (option.image || option.icon) {
        return <RecordChip name={option.label} image={option.image} icon={option.icon} shape={option.circular ? 'rounded-full' : 'rounded'} />;
    }

    return (
        <span className="flex min-w-0 items-center gap-2">
            {option.color && <span aria-hidden="true" className="size-2 shrink-0 rounded-full" style={{ backgroundColor: option.color }} />}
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

export function PickerBar({ title, onClose }: { title: string; onClose: () => void }) {
    const t = useStrings();

    return (
        <div className="flex items-center justify-between border-b py-1 pr-1 pl-4 sm:hidden">
            <span className="text-base font-semibold">{title}</span>
            <Button variant="ghost" tabIndex={-1} aria-label={t('ui.close')} className="size-11" onClick={onClose}>
                <X className="size-5" />
            </Button>
        </div>
    );
}
