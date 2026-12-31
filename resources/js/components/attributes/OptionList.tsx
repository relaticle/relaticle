import { GripVertical, Plus, X } from 'lucide-react';
import { useId, type ReactNode } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Field, FieldError } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { useDragOrder } from '../../lib/drag-order';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { controlSize } from '../form/Picker';

export type Option = { key: string; name: string };

let made = 0;

export const newOption = (name = ''): Option => ({ key: `new-${++made}`, name });

// The server names a wrong option by its place in the list it was sent.
export const optionErrors = (errors: Record<string, string>, sent: Option[]) => Object.fromEntries(sent.flatMap(({ key }, at) => (errors[`options.${at}.name`] ? [[key, errors[`options.${at}.name`]!]] : [])));

type Props<Row extends Option> = {
    label: ReactNode;
    // What a row holds, and what the button under the list says.
    words: { name: string; add: string };
    options: Row[];
    // By the key of the option.
    errors: Record<string, string>;
    error?: string;
    // In a frame of its own, as in the settings.
    isFramed?: boolean;
    // Leaves the last row without a cross.
    keepsOne?: boolean;
    more?: (option: Row, change: (changed: Partial<Row>) => void) => ReactNode;
    onAdd?: () => Row;
    onChange: (options: Row[]) => void;
};

// The options of an attribute: rows to name, drag, take away and add.
export function OptionList<Row extends Option>({ label, words, options, errors, error, isFramed = false, keepsOne = false, more, onAdd, onChange }: Props<Row>) {
    const t = useStrings();
    const id = useId();
    const byKey = new Map(options.map((option) => [option.key, option]));
    const { order, start } = useDragOrder(
        options.map(({ key }) => key),
        (keys) => onChange(keys.flatMap((key) => byKey.get(key) ?? [])),
    );
    const inputId = (key: string) => `${id}-${key}`;
    const focus = (key?: string) => key && focusSoon(`#${CSS.escape(inputId(key))}`);

    const add = (option: Row) => {
        onChange([...options, option]);
        focus(option.key);
    };

    const row = (option: Row) => {
        const { key, name } = option;
        const at = options.indexOf(option);
        const wrong = errors[key];
        const change = (changed: Partial<Row>) => onChange(options.map((other) => (other.key === key ? { ...other, ...changed } : other)));

        return (
            <div key={key} data-drag-key={key} className={cn('flex flex-col gap-1', isFramed && 'border-gray-200 bg-popover sm:not-last:border-b sm:px-3 sm:py-2 dark:border-white/10')}>
                <div className={cn('flex items-center gap-1', isFramed && 'max-sm:flex-wrap sm:gap-2')}>
                    {options.length > 1 && (
                        <span title={t('ui.move_option')} className="flex h-9 w-6 shrink-0 cursor-grab touch-none items-center justify-center text-muted-foreground max-sm:h-11 max-sm:w-8" onPointerDown={start(key)}>
                            <GripVertical className="size-4" />
                        </span>
                    )}
                    <Input
                        id={inputId(key)}
                        type="text"
                        value={name}
                        required
                        maxLength={255}
                        placeholder={words.name}
                        aria-label={words.name}
                        aria-invalid={wrong ? true : undefined}
                        aria-describedby={wrong && `${inputId(key)}-note`}
                        className={cn(controlSize, 'min-w-0 flex-1')}
                        onChange={(event) => change({ name: event.target.value } as Partial<Row>)}
                    />
                    {more?.(option, change)}
                    {(!keepsOne || options.length > 1) && (
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label={`${t('ui.delete_option')} ${name}`.trim()}
                            title={t('ui.delete_option')}
                            className="text-muted-foreground max-sm:size-11"
                            onClick={() => {
                                onChange(options.filter((other) => other.key !== key));
                                focus((options[at + 1] ?? options[at - 1])?.key);
                            }}
                        >
                            <X />
                        </Button>
                    )}
                </div>
                {wrong && <FieldError id={`${inputId(key)}-note`}>{wrong}</FieldError>}
            </div>
        );
    };

    return (
        <Field role="group" aria-labelledby={`${id}-label`} data-invalid={error ? true : undefined}>
            <span id={`${id}-label`} className="text-sm font-medium">
                {label}
            </span>
            {options.length > 0 && (
                <div className={cn('flex flex-col', isFramed ? 'border-gray-200 max-sm:gap-2 sm:overflow-hidden sm:rounded-lg sm:border dark:border-white/10' : 'gap-2')}>{order.flatMap((key) => (byKey.has(key) ? [row(byKey.get(key)!)] : []))}</div>
            )}
            {onAdd && (
                <Button variant={isFramed ? 'outline' : 'ghost'} className={cn('w-fit! self-start max-sm:h-11', !isFramed && 'text-muted-foreground')} onClick={() => add(onAdd())}>
                    <Plus />
                    {words.add}
                </Button>
            )}
            {error && <FieldError>{error}</FieldError>}
        </Field>
    );
}
