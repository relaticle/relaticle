import type { ComponentProps } from 'react';
import { cn } from 'cn';
import { Field, FieldError, FieldTitle } from '@/components/ui/field';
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
