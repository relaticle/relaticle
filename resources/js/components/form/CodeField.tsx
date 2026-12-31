import { OTPField } from '@base-ui/react/otp-field';
import { useId } from 'react';
import { cn } from 'cn';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Required } from './Required';

const LENGTH = 6;

// A form that leaves the page sends the code under its `name`, and every other one reads it from `onChange`.
type Props = { label: string; error?: string; isWide?: boolean; autoFocus?: boolean; name?: string; value?: string; onChange?: (value: string) => void };

// The six digits of an authenticator app, which a phone or a paste fills in at once.
export function CodeField({ label, error, isWide = false, autoFocus, name, value, onChange }: Props) {
    const id = useId();

    return (
        <Field data-invalid={error ? true : undefined}>
            <FieldLabel htmlFor={id} className={cn(isWide && 'justify-center text-gray-950 dark:text-white')}>
                {isWide ? label : <Required>{label}</Required>}
            </FieldLabel>
            <OTPField.Root id={id} name={name} length={LENGTH} value={value} required aria-describedby={error ? `${id}-error` : undefined} className="flex gap-2" onValueChange={onChange}>
                {Array.from({ length: LENGTH }, (_, index) => (
                    <OTPField.Input
                        key={index}
                        aria-label={index === 0 ? undefined : `${label}, ${index + 1}/${LENGTH}`}
                        aria-invalid={error ? true : undefined}
                        autoFocus={autoFocus && index === 0}
                        render={<Input className={cn('px-0 text-center', isWide ? 'h-11 min-w-0 flex-1 max-sm:h-13 max-sm:text-xl' : 'h-10 w-9 max-sm:h-12 max-sm:w-full max-sm:max-w-12')} />}
                    />
                ))}
            </OTPField.Root>
            {error && <FieldError id={`${id}-error`} className={cn(isWide && 'text-center')}>{error}</FieldError>}
        </Field>
    );
}
