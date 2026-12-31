import { X } from 'lucide-react';
import { useId, useRef, type ChangeEvent, type FormEvent, type ReactNode } from 'react';
import { cn } from 'cn';
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Dialog as DialogRoot, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Field, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { InputGroup, InputGroupAddon, InputGroupInput } from '@/components/ui/input-group';
import { useStrings } from '../lib/strings';

const touch = 'max-sm:h-11 max-sm:text-base';
const WIDTHS = { md: 'sm:max-w-md', lg: 'sm:max-w-lg', xl: 'sm:max-w-xl', '2xl': 'sm:max-w-2xl', '3xl': 'sm:max-w-3xl' };

type Props = {
    heading: ReactNode;
    description?: ReactNode;
    // Null leaves the button out.
    submit: ReactNode;
    cancel?: string | null;
    // Holds something that is shown only once, so a click beside it does not close it.
    isPinned?: boolean;
    tone?: 'primary' | 'danger';
    width?: keyof typeof WIDTHS;
    busy?: boolean;
    children?: ReactNode;
    footer?: ReactNode;
    onSubmit: () => void;
    onClose: () => void;
};

// Drawn while it is open. With nothing to fill in it is a question, which a click beside it does not answer.
export function Dialog({ heading, description, submit, cancel, isPinned = false, tone = 'primary', width = 'md', busy = false, children, footer, onSubmit, onClose }: Props) {
    const t = useStrings();
    const id = useId();
    const form = useRef<HTMLFormElement>(null);
    const closed = (open: boolean) => !open && onClose();
    const confirm = { type: 'submit' as const, form: id, disabled: busy, focusableWhenDisabled: true, variant: tone === 'danger' ? ('destructive' as const) : ('default' as const), className: touch };

    const save = (event: FormEvent) => {
        event.preventDefault();
        event.stopPropagation();

        if (!busy) {
            onSubmit();
        }
    };

    // The words already in the first field are selected, so typing replaces them.
    const startingField = () => {
        const field = form.current?.querySelector<HTMLElement>('[data-starts-here] input') ?? form.current?.querySelector<HTMLElement>('input:not([type=radio]), textarea, [role=radio][aria-checked=true], button:not([role=radio])');

        if (field instanceof HTMLInputElement) {
            field.select();
        }

        return field ?? true;
    };

    if (!children) {
        return (
            <AlertDialog open onOpenChange={closed}>
                <AlertDialogContent initialFocus={() => document.querySelector<HTMLElement>(`[form="${CSS.escape(id)}"]`)}>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{heading}</AlertDialogTitle>
                        <AlertDialogDescription className="wrap-anywhere whitespace-pre-line">{description}</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel className={touch}>{cancel ?? t('ui.cancel')}</AlertDialogCancel>
                        <form id={id} className="contents" onSubmit={save}>
                            <Button {...confirm}>{submit}</Button>
                        </form>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        );
    }

    return (
        <DialogRoot open disablePointerDismissal={isPinned} onOpenChange={closed}>
            <DialogContent
                showCloseButton={false}
                className={cn('max-h-[calc(100dvh-2rem)] grid-rows-[auto_minmax(0,1fr)_auto]', WIDTHS[width])}
                initialFocus={startingField}
            >
                <DialogHeader className="pr-8">
                    <DialogTitle>{heading}</DialogTitle>
                    {description && <DialogDescription>{description}</DialogDescription>}
                    <CornerClose />
                </DialogHeader>
                <form ref={form} id={id} className="-mx-4 flex flex-col gap-4 overflow-y-auto px-4 py-1" onSubmit={save}>
                    {children}
                </form>
                <DialogFooter>
                    {footer}
                    {cancel !== null && <DialogClose render={<Button variant="outline" className={touch} />}>{cancel ?? t('ui.cancel')}</DialogClose>}
                    {submit !== null && <Button {...confirm}>{submit}</Button>}
                </DialogFooter>
            </DialogContent>
        </DialogRoot>
    );
}

export function CornerClose() {
    const t = useStrings();

    return (
        <DialogClose render={<Button variant="ghost" size="icon-sm" tabIndex={-1} aria-label={t('ui.close')} className="absolute top-2 right-2 text-muted-foreground max-sm:size-11" />}>
            <X />
        </DialogClose>
    );
}

type FieldProps = {
    label: string;
    value: string;
    onChange: (value: string) => void;
    onBlur?: () => void;
    // Stands before the text and is not part of it, such as the start of an address.
    prefix?: string;
    hint?: string;
    error?: string;
    placeholder?: string;
    type?: string;
    autoComplete?: string;
    maxLength?: number;
    // Of a number.
    min?: number;
    max?: number;
    required?: boolean;
    disabled?: boolean;
};

export function TextField({ label, value, onChange, onBlur, prefix, hint, error, placeholder, type = 'text', autoComplete, maxLength = 255, min, max, required = false, disabled }: FieldProps) {
    const id = useId();
    const input = {
        id,
        type,
        autoComplete,
        value,
        required,
        maxLength,
        min,
        max,
        placeholder,
        disabled,
        'aria-invalid': error ? true : undefined,
        'aria-describedby': error || hint ? `${id}-note` : undefined,
        onBlur,
        onChange: (event: ChangeEvent<HTMLInputElement>) => onChange(event.target.value),
    };

    return (
        <Field data-invalid={error ? true : undefined}>
            <FieldLabel htmlFor={id}>
                <span>
                    {label}
                    {required && (
                        <sup aria-hidden="true" className="text-destructive">
                            *
                        </sup>
                    )}
                </span>
            </FieldLabel>
            {prefix ? (
                <InputGroup className="h-9 max-sm:h-auto max-sm:flex-col max-sm:items-start">
                    <InputGroupAddon className="h-full border-r px-3 font-normal max-sm:h-auto max-sm:border-r-0 max-sm:pt-2 max-sm:pb-0">{prefix}</InputGroupAddon>
                    <InputGroupInput {...input} className="px-3! disabled:opacity-100 max-sm:h-12 max-sm:w-full max-sm:flex-none max-sm:text-base" />
                </InputGroup>
            ) : (
                <Input {...input} className="h-9 max-sm:h-12 max-sm:text-base" />
            )}
            {error ? <FieldError id={`${id}-note`}>{error}</FieldError> : hint && <FieldDescription id={`${id}-note`}>{hint}</FieldDescription>}
        </Field>
    );
}
