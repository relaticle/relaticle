import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { FieldError } from '@/components/ui/field';
import { PathIcon } from '../PathIcon';
import type { Level } from './types';

type Props = { label: string; levels: Level[]; value: string | null; error?: string; onChange: (value: string) => void };

// How much of an email others see, one card for each level.
export function LevelCards({ label, levels, value, error, onChange }: Props) {
    return (
        <>
            <RadioGroup aria-label={label} value={value} onValueChange={(next) => onChange(next as string)}>
                {levels.map((level) => (
                    <label
                        key={level.value}
                        className="group/level flex cursor-pointer items-start gap-3 rounded-xl border p-4 hover:bg-muted has-focus-visible:ring-3 has-focus-visible:ring-ring/50 has-data-checked:border-primary has-data-checked:bg-primary/5 dark:has-data-checked:bg-primary/10"
                    >
                        <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground group-has-data-checked/level:bg-primary/10 group-has-data-checked/level:text-primary">
                            <PathIcon d={level.icon} className="size-5" />
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="block text-sm font-medium group-has-data-checked/level:text-primary max-sm:text-base">{level.label}</span>
                            <span className="mt-0.5 block text-sm text-muted-foreground">{level.description}</span>
                        </span>
                        <RadioGroupItem value={level.value} aria-label={level.label} className="mt-1 focus-visible:ring-0" />
                    </label>
                ))}
            </RadioGroup>
            {error && <FieldError>{error}</FieldError>}
        </>
    );
}
