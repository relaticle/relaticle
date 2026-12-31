import { Eye, EyeOff } from 'lucide-react';
import { useId, useState } from 'react';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { InputGroup, InputGroupAddon, InputGroupButton, InputGroupInput } from '@/components/ui/input-group';
import { useStrings } from '../../lib/strings';
import { Required } from './Required';

type Props = { label: string; value: string; error?: string; autoComplete: 'new-password' | 'current-password'; onChange: (value: string) => void };

export function PasswordField({ label, value, error, autoComplete, onChange }: Props) {
    const t = useStrings();
    const id = useId();
    const [isShown, setIsShown] = useState(false);
    const Icon = isShown ? EyeOff : Eye;

    return (
        <Field data-invalid={error ? true : undefined}>
            <FieldLabel htmlFor={id}>
                <Required>{label}</Required>
            </FieldLabel>
            <InputGroup className="h-9 max-sm:h-12">
                <InputGroupInput
                    id={id}
                    type={isShown ? 'text' : 'password'}
                    value={value}
                    required
                    autoComplete={autoComplete}
                    autoCapitalize="none"
                    spellCheck={false}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? `${id}-error` : undefined}
                    className="max-sm:text-base"
                    onChange={(event) => onChange(event.target.value)}
                />
                <InputGroupAddon align="inline-end">
                    <InputGroupButton size="icon-xs" aria-label={t(isShown ? 'reveal.hide' : 'reveal.show')} className="text-muted-foreground max-sm:size-11" onClick={() => setIsShown(!isShown)}>
                        <Icon />
                    </InputGroupButton>
                </InputGroupAddon>
            </InputGroup>
            {error && <FieldError id={`${id}-error`}>{error}</FieldError>}
        </Field>
    );
}
