import { OTPField } from '@base-ui/react/otp-field';
import { useId } from 'react';
import { cn } from 'cn';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Required } from './Required';

const LENGTH = 6;

type Props = { label: string; value: string; error?: string; onChange: (value: string) => void };

// The six digits of an authenticator app, which a phone or a paste fills in at once.
export function CodeField({ label, value, error, onChange }: Props) {
    const id = useId();

    return (
        <Field data-invalid={error ? true : undefined}>
            <FieldLabel htmlFor={id}>
                <Required>{label}</Required>
            </FieldLabel>
            <OTPField.Root id={id} length={LENGTH} value={value} required aria-describedby={error ? `${id}-error` : undefined} className="flex gap-2" onValueChange={onChange}>
                {Array.from({ length: LENGTH }, (_, index) => (
                    <OTPField.Input
                        key={index}
                        aria-label={index === 0 ? undefined : `${label}, ${index + 1}/${LENGTH}`}
                        aria-invalid={error ? true : undefined}
                        render={<Input className={cn('h-10 w-9 px-0 text-center max-sm:h-12 max-sm:w-full max-sm:max-w-12')} />}
                    />
                ))}
            </OTPField.Root>
            {error && <FieldError id={`${id}-error`}>{error}</FieldError>}
        </Field>
    );
}
