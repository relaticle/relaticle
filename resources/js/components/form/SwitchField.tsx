import { useId } from 'react';
import { Field, FieldContent, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field';
import { Switch } from '@/components/ui/switch';

export function SwitchField({ label, hint, error, checked, disabled, onChange }: { label: string; hint?: string; error?: string; checked: boolean; disabled?: boolean; onChange: (checked: boolean) => void }) {
    const id = useId();

    return (
        <Field orientation="horizontal" className="max-sm:min-h-12">
            <Switch id={id} checked={checked} disabled={disabled} aria-describedby={hint && `${id}-hint`} onCheckedChange={onChange} />
            <FieldContent>
                <FieldLabel htmlFor={id}>{label}</FieldLabel>
                {hint && <FieldDescription id={`${id}-hint`}>{hint}</FieldDescription>}
                {error && <FieldError>{error}</FieldError>}
            </FieldContent>
        </Field>
    );
}
