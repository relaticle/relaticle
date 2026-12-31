import { useId, type ComponentProps } from 'react';
import { cn } from 'cn';
import { Field, FieldContent, FieldDescription, FieldError, FieldLabel, FieldTitle } from '@/components/ui/field';
import { Switch } from '@/components/ui/switch';
import { EmailText } from './EmailText';

// The text of a signature or a template, inside its form.
export function TextBox({ label, error, ...text }: Omit<ComponentProps<typeof EmailText>, 'className'> & { error?: string }) {
    return (
        <Field data-invalid={error ? true : undefined}>
            <FieldTitle>
                <span>
                    {label}
                    <sup aria-hidden="true" className="text-destructive">
                        *
                    </sup>
                </span>
            </FieldTitle>
            <EmailText label={label} hasLink {...text} className={cn('min-h-40 rounded-lg border border-input px-3 text-foreground', error && 'border-destructive')} />
            {error && <FieldError>{error}</FieldError>}
        </Field>
    );
}

export function SwitchField({ label, hint, checked, disabled, onChange }: { label: string; hint?: string; checked: boolean; disabled?: boolean; onChange: (checked: boolean) => void }) {
    const id = useId();

    return (
        <Field orientation="horizontal" className="max-sm:min-h-12">
            <Switch id={id} checked={checked} disabled={disabled} aria-describedby={hint && `${id}-hint`} onCheckedChange={onChange} />
            <FieldContent>
                <FieldLabel htmlFor={id}>{label}</FieldLabel>
                {hint && <FieldDescription id={`${id}-hint`}>{hint}</FieldDescription>}
            </FieldContent>
        </Field>
    );
}
