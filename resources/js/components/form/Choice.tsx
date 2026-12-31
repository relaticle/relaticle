import { useId, useState, type ReactNode } from 'react';
import { cn } from 'cn';
import { Field, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field';
import { Select, SelectContent, SelectItem, SelectTrigger } from '@/components/ui/select';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';
import { controlSize } from './Picker';
import { SheetBar } from '../SheetBar';
import { Required } from './Required';

type Entry = { value: string; label: string; icon?: string; color?: string; description?: string; disabled?: boolean };
type Props = {
    label: string;
    // For a choice that says in its row what it is.
    isLabelHidden?: boolean;
    value: string | null;
    placeholder?: string;
    error?: string;
    note?: string;
    hint?: ReactNode;
    required?: boolean;
    disabled?: boolean;
    choices: Entry[];
    className?: string;
    onChange: (value: string) => void;
};

// One value out of a short list, inside a form.
export function Choice({ label, isLabelHidden = false, value, placeholder, error, note, hint, required = false, disabled, choices, className, onChange }: Props) {
    const t = useStrings();
    const id = useId();
    const [isOpen, setIsOpen] = useState(false);
    const chosen = choices.find((choice) => choice.value === value);

    return (
        <Field data-invalid={error ? true : undefined} className={className}>
            <div className={isLabelHidden ? 'sr-only' : 'flex items-center justify-between gap-2'}>
                <FieldLabel id={`${id}-label`} htmlFor={id}>
                    {required ? <Required>{label}</Required> : label}
                </FieldLabel>
                {hint}
            </div>
            <Select open={isOpen} onOpenChange={setIsOpen} value={value} required={required} disabled={disabled} onValueChange={(next: string | null) => next && onChange(next)}>
                <SelectTrigger id={id} aria-labelledby={`${id}-label ${id}`} aria-invalid={error ? true : undefined} aria-describedby={error || note ? `${id}-note` : undefined} className={cn(controlSize, 'w-full data-[size=default]:h-9 max-sm:data-[size=default]:h-12')}>
                    {chosen ? <Label {...chosen} /> : <span className="text-muted-foreground">{placeholder ?? t('form.choose')}</span>}
                </SelectTrigger>
                <SelectContent alignItemWithTrigger={false} aria-label={label} heading={<SheetBar title={label} onClose={() => setIsOpen(false)} />}>
                    {choices.map((choice) => (
                        <SelectItem key={choice.value} value={choice.value} disabled={choice.disabled} className="max-sm:min-h-12 max-sm:px-4 max-sm:text-base">
                            <span className="flex min-w-0 flex-col whitespace-normal">
                                <Label {...choice} />
                                {choice.description && <span className="pl-6 text-xs text-muted-foreground max-sm:text-sm">{choice.description}</span>}
                            </span>
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            {error ? <FieldError id={`${id}-note`}>{error}</FieldError> : note && <FieldDescription id={`${id}-note`}>{note}</FieldDescription>}
        </Field>
    );
}

const Label = ({ label, icon, color }: Entry) => (
    <span className="flex min-w-0 items-center gap-2">
        {color && <span aria-hidden="true" className="size-2.5 shrink-0 rounded-full" style={{ backgroundColor: color }} />}
        {icon && <PathIcon d={icon} className="lucide size-4 shrink-0 text-muted-foreground" />}
        <span className="truncate">{label}</span>
    </span>
);
