import { cn } from 'cn';
import { useId } from 'react';
import { buttonVariants } from '@/components/ui/button';
import { Field, FieldError } from '@/components/ui/field';
import { Required } from '../form/Required';
import { PathIcon } from '../PathIcon';
import { paperLook } from '../standalone/WideButton';

export type Choice = { value: string; label: string; icon?: string; isLogo?: boolean };

type Props = { name: string; label: string; isLabelHidden?: boolean; required?: boolean; isMany?: boolean; choices: Choice[]; chosen: string[]; error?: string; onChange: (chosen: string[]) => void };

const look = cn(
    buttonVariants({ variant: 'outline' }),
    paperLook,
    'group/choice h-9 cursor-pointer shadow-none px-2.75 text-gray-950 max-sm:h-12 max-sm:rounded-xl max-sm:px-3.75 max-sm:text-base dark:text-white',
    'has-checked:border-transparent has-checked:bg-primary has-checked:text-primary-foreground has-checked:hover:bg-primary-700 dark:has-checked:hover:bg-primary/80',
    'has-focus-visible:border-ring has-focus-visible:ring-3 has-focus-visible:ring-ring/50',
);

// All answers in sight, as buttons: one of them, or as many as apply.
export function ChoiceButtons({ name, label, isLabelHidden = false, required = false, isMany = false, choices, chosen, error, onChange }: Props) {
    const id = useId();
    const toggle = (value: string) => onChange(isMany ? (chosen.includes(value) ? chosen.filter((other) => other !== value) : [...chosen, value]) : [value]);

    return (
        <Field role={isMany ? 'group' : 'radiogroup'} aria-labelledby={`${id}-label`} aria-describedby={error ? `${id}-note` : undefined} aria-required={!isMany && required ? true : undefined} data-invalid={error ? true : undefined}>
            <span id={`${id}-label`} className={cn('text-sm font-medium text-gray-950 dark:text-white', isLabelHidden && 'sr-only')}>
                {required ? <Required>{label}</Required> : label}
            </span>
            <div className="flex flex-wrap gap-3 max-sm:gap-2.5">
                {choices.map(({ value, label: text, icon, isLogo }) => (
                    <label key={value} className={look}>
                        <input type={isMany ? 'checkbox' : 'radio'} name={name} value={value} checked={chosen.includes(value)} aria-invalid={error ? true : undefined} className="sr-only" onChange={() => toggle(value)} />
                        {icon && <PathIcon d={icon} {...(isLogo ? { fill: 'currentColor', stroke: 'none' } : {})} className="size-5 text-gray-400 group-has-checked/choice:text-primary-foreground dark:text-gray-500 dark:group-has-checked/choice:text-primary-foreground" />}
                        {text}
                    </label>
                ))}
            </div>
            {error && <FieldError id={`${id}-note`}>{error}</FieldError>}
        </Field>
    );
}
