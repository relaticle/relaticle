import { useState } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger } from '@/components/ui/select';
import { useStrings } from '../../lib/strings';
import { ClearButton, controlSize, OptionLabel, Picker } from './Picker';
import { SheetBar } from '../SheetBar';
import type { ControlProps, FormOption } from './types';

const SEARCH_THRESHOLD = 8;

const optionsOf = (field: { options?: FormOption[] }) => field.options ?? [];

export function SelectControl({ id, field, value, error, onChange, onShut }: ControlProps<string | null>) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const options = optionsOf(field);
    const chosen = options.find((option) => option.id === String(value));
    const placeholder = field.placeholder ?? t('form.choose');
    const describedBy = error && `${id}-error`;

    if (options.length > SEARCH_THRESHOLD || field.type === 'members' || onShut) {
        return (
            <Picker
                id={id}
                label={field.label}
                options={options}
                chosen={chosen ? [chosen] : []}
                placeholder={placeholder}
                searchLabel={t('form.search')}
                disabled={field.readOnly}
                invalid={error !== undefined}
                describedBy={describedBy}
                onChange={([option]) => onChange(option?.id ?? null)}
                onShut={onShut}
            />
        );
    }

    return (
        <div className="relative">
            <Select open={isOpen} onOpenChange={setIsOpen} value={chosen?.id ?? null} disabled={field.readOnly} onValueChange={(next: string | null) => onChange(next)}>
                <SelectTrigger id={id} aria-labelledby={`${id}-label ${id}`} aria-invalid={error ? true : undefined} aria-describedby={describedBy} className={cn(controlSize, 'w-full data-[size=default]:h-9 max-sm:data-[size=default]:h-12', chosen && 'pr-2')}>
                    {chosen ? <OptionLabel option={chosen} /> : <span className="text-muted-foreground">{placeholder}</span>}
                </SelectTrigger>
                <SelectContent alignItemWithTrigger={false} aria-label={field.label} heading={<SheetBar title={field.label} onClose={() => setIsOpen(false)} />}>
                    {options.length === 0 && <p className="p-2 text-muted-foreground">{t('form.no_options')}</p>}
                    {options.map((option) => (
                        <SelectItem key={option.id} value={option.id} className="max-sm:min-h-12 max-sm:px-4 max-sm:text-base">
                            <OptionLabel option={option} />
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            {chosen && !field.readOnly && <ClearButton onClear={() => onChange(null)} />}
        </div>
    );
}

export function MultiSelectControl({ id, field, value, error, onChange, onShut }: ControlProps<string[]>) {
    const t = useStrings();

    return (
        <Picker
            id={id}
            label={field.label}
            options={optionsOf(field)}
            chosen={optionsOf(field).filter((option) => value.includes(option.id))}
            isMultiple
            isOneLine={field.type === 'members'}
            placeholder={field.placeholder ?? t('form.choose')}
            searchLabel={t('form.search')}
            disabled={field.readOnly}
            invalid={error !== undefined}
            describedBy={error && `${id}-error`}
            onChange={(chosen) => onChange(chosen.map((option) => option.id))}
            onShut={onShut}
        />
    );
}

export function RadioControl({ id, field, value, onChange }: ControlProps<string | null>) {
    return (
        <RadioGroup aria-labelledby={`${id}-label`} value={value === null ? null : String(value)} disabled={field.readOnly} onValueChange={(next) => onChange(next as string)} className="max-sm:gap-0">
            {optionsOf(field).map((option) => (
                <Label key={option.id} className="font-normal max-sm:min-h-11 max-sm:text-base">
                    <RadioGroupItem value={option.id} className="max-sm:size-5" />
                    <OptionLabel option={option} />
                </Label>
            ))}
        </RadioGroup>
    );
}

export function CheckboxListControl({ id, field, value, onChange }: ControlProps<string[]>) {
    return (
        <div role="group" aria-labelledby={`${id}-label`} className="grid gap-2 max-sm:gap-0">
            {optionsOf(field).map((option) => (
                <Label key={option.id} className="font-normal max-sm:min-h-11 max-sm:text-base">
                    <Checkbox checked={value.includes(option.id)} disabled={field.readOnly} className="max-sm:size-5" onCheckedChange={(isChecked) => onChange(isChecked ? [...value, option.id] : value.filter((other) => other !== option.id))} />
                    <OptionLabel option={option} />
                </Label>
            ))}
        </div>
    );
}

export function ToggleButtonsControl({ id, field, value, onChange }: ControlProps<string | null>) {
    return (
        <div role="group" aria-labelledby={`${id}-label`} className="flex flex-wrap gap-2">
            {optionsOf(field).map((option) => {
                const isChosen = option.id === String(value);

                return (
                    <Button key={option.id} variant={isChosen ? 'default' : 'outline'} aria-pressed={isChosen} disabled={field.readOnly} className="max-sm:h-11 max-sm:text-base" onClick={() => onChange(isChosen ? null : option.id)}>
                        <OptionLabel option={option} />
                    </Button>
                );
            })}
        </div>
    );
}
