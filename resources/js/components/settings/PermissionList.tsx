import { useId } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldError, FieldTitle } from '@/components/ui/field';
import { Label } from '@/components/ui/label';
import { useStrings } from '../../lib/strings';
import { Required } from '../form/Required';

export type Permission = { value: string; label: string };

type Props = { permissions: Permission[]; chosen: string[]; error?: string; onChange: (chosen: string[]) => void };

// What a token may do. The two columns read downwards.
export function PermissionList({ permissions, chosen, error, onChange }: Props) {
    const t = useStrings();
    const id = useId();

    return (
        <Field data-invalid={error ? true : undefined}>
            <FieldTitle id={id}>
                <Required>{t('form.permissions')}</Required>
            </FieldTitle>
            <div role="group" aria-labelledby={id} aria-describedby={error ? `${id}-note` : undefined} className="gap-x-4 sm:-mt-2 sm:-mb-1 lg:columns-2">
                {permissions.map(({ value, label }) => (
                    <Label key={value} className="flex h-10 break-inside-avoid gap-3 text-foreground max-sm:h-12 max-sm:text-base">
                        <Checkbox
                            checked={chosen.includes(value)}
                            aria-invalid={error ? true : undefined}
                            className="max-sm:size-5"
                            onCheckedChange={(isChecked) => onChange(isChecked ? [...chosen, value] : chosen.filter((other) => other !== value))}
                        />
                        {label}
                    </Label>
                ))}
            </div>
            {error && <FieldError id={`${id}-note`}>{error}</FieldError>}
        </Field>
    );
}
