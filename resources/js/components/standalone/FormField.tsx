import { cn } from 'cn';
import { Eye, EyeOff } from 'lucide-react';
import { useId, useState, type ComponentProps, type ReactNode } from 'react';
import { Field, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { InputGroup, InputGroupAddon, InputGroupButton, InputGroupInput } from '@/components/ui/input-group';
import { useStrings } from '../../lib/strings';
import { Required } from '../form/Required';

const height = 'h-9 max-sm:h-12';
const paper = 'border-gray-950/10 bg-white shadow-sm dark:border-white/20 dark:bg-white/5';
const text = 'text-base text-gray-950 placeholder:text-gray-400 dark:placeholder:text-gray-500 sm:text-sm md:text-sm disabled:bg-gray-50 disabled:text-gray-500 disabled:opacity-100 dark:text-white dark:disabled:border-white/10 dark:disabled:bg-transparent dark:disabled:text-gray-400';

type Props = ComponentProps<'input'> & { label: string; isLabelHidden?: boolean; isMarked?: boolean; above?: ReactNode; below?: string; error?: string; before?: string };

// `above` stands over the field at its end, `below` explains it, and `before` is a fixed start of what is typed.
export function FormField({ label, isLabelHidden = false, isMarked = false, above, below, error, before, type = 'text', className, ...input }: Props) {
    const t = useStrings();
    const id = useId();
    const [isShown, setIsShown] = useState(false);
    const isPassword = type === 'password';
    const control = { ...input, id, 'aria-invalid': error ? true : undefined, 'aria-describedby': error || below ? `${id}-note` : undefined };

    return (
        <Field data-invalid={error ? true : undefined}>
            <FieldLabel htmlFor={id} className={cn('text-gray-950 dark:text-white', isLabelHidden && 'sr-only')}>
                {isMarked ? <Required>{label}</Required> : label}
            </FieldLabel>
            {above}
            {isPassword || before ? (
                <InputGroup className={cn(height, paper)}>
                    {before && <InputGroupAddon className="max-w-1/2 shrink cursor-default self-stretch border-r border-gray-200 pr-3 pl-3 font-normal dark:border-white/10"><span className="truncate">{before}</span></InputGroupAddon>}
                    <InputGroupInput {...control} type={isPassword && isShown ? 'text' : type} className={cn('h-full px-3 pl-3!', text, className)} />
                    {isPassword && (
                        <InputGroupAddon align="inline-end" className="self-stretch border-l border-gray-200 py-0 pr-1.5 pl-1.5 dark:border-white/10">
                            <InputGroupButton size="icon-sm" aria-label={t(isShown ? 'ui.hide_password' : 'ui.show_password')} className="mr-0! text-gray-500 max-sm:size-11" onClick={() => setIsShown(!isShown)}>
                                {isShown ? <EyeOff className="size-5!" /> : <Eye className="size-5!" />}
                            </InputGroupButton>
                        </InputGroupAddon>
                    )}
                </InputGroup>
            ) : (
                <Input {...control} type={type} className={cn(height, paper, 'px-3', text, className)} />
            )}
            {(below || error) && (
                <div id={`${id}-note`} className="flex flex-col gap-2">
                    {below && <FieldDescription className="text-gray-600 dark:text-gray-400">{below}</FieldDescription>}
                    {error && <FieldError>{error}</FieldError>}
                </div>
            )}
        </Field>
    );
}
