import { GripVertical, Plus, X } from 'lucide-react';
import { useId, useRef, useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger } from '@/components/ui/select';
import { useDragOrder } from '../../lib/drag-order';
import { Refused, request } from '../../lib/http';
import { ATTRIBUTE_REQUESTED } from '../../lib/new-attribute';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';
import { useWindowEvent } from '../../lib/window-event';
import { Dialog, TextField } from '../Dialog';
import { controlSize, PickerBar } from '../form/Picker';
import { PathIcon } from '../PathIcon';
import type { CompaniesTable } from './useCompaniesTable';

const DEFAULT_TYPE = 'text';

export function NewAttribute({ table }: { table: CompaniesTable }) {
    const [asked, setAsked] = useState<{ type?: string } | null>(null);

    useWindowEvent<{ type?: string }>(ATTRIBUTE_REQUESTED, setAsked);

    return asked && <NewAttributeDialog table={table} preset={asked.type ?? DEFAULT_TYPE} onClose={() => setAsked(null)} />;
}

function NewAttributeDialog({ table, preset, onClose }: { table: CompaniesTable; preset: string; onClose: () => void }) {
    const t = useStrings();
    const { attributeTypes, attributeTargets, limits, urls } = table.page;
    const [name, setName] = useState('');
    const [type, setType] = useState(preset);
    const [options, setOptions] = useState<Option[]>([{ key: '0', name: '' }]);
    const [target, setTarget] = useState<string | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const chosen = attributeTypes.find((entry) => entry.type === type);

    const create = async () => {
        setBusy(true);

        try {
            const toast = await request<Toast>(`${urls.list}/attributes`, {
                method: 'POST',
                body: { name, type, ...(chosen?.hasOptions && { options: options.map((option) => ({ name: option.name })) }), ...(chosen?.isLink && { lookup_type: target }) },
            });

            showToast(toast);
            table.read();
            onClose();
        } catch (failure) {
            if (failure instanceof Refused) {
                setErrors(failure.errors);
            } else {
                tellFailure();
            }

            setBusy(false);
        }
    };

    return (
        <Dialog heading={t('views.create_attribute')} submit={t('views.create_attribute_submit')} busy={busy} onSubmit={() => void create()} onClose={onClose}>
            <TextField label={t('views.attribute_name')} value={name} onChange={setName} error={errors.name} maxLength={limits.attributeName} required />
            <Choice
                label={t('views.attribute_type')}
                value={type}
                error={errors.type}
                choices={attributeTypes.map((entry) => ({
                    value: entry.type,
                    label: (
                        <span className="flex items-center gap-2">
                            {entry.icon && <PathIcon d={entry.icon} className="lucide size-4 shrink-0 text-muted-foreground" />}
                            {entry.label}
                        </span>
                    ),
                }))}
                onChange={setType}
            />
            {chosen?.hasOptions && <Options options={options} errors={errors} max={limits.attributeOptions} onChange={setOptions} />}
            {chosen?.isLink && <Choice label={t('views.attribute_lookup')} value={target} error={errors.lookup_type} choices={Object.entries(attributeTargets).map(([value, label]) => ({ value, label }))} onChange={setTarget} />}
        </Dialog>
    );
}

const Required = ({ children }: { children: ReactNode }) => (
    <span>
        {children}
        <sup aria-hidden="true" className="text-destructive">
            *
        </sup>
    </span>
);

type ChoiceProps = { label: string; value: string | null; error?: string; choices: { value: string; label: ReactNode }[]; onChange: (value: string) => void };

function Choice({ label, value, error, choices, onChange }: ChoiceProps) {
    const t = useStrings();
    const id = useId();
    const [isOpen, setIsOpen] = useState(false);

    return (
        <Field data-invalid={error ? true : undefined}>
            <FieldLabel id={`${id}-label`} htmlFor={id}>
                <Required>{label}</Required>
            </FieldLabel>
            <Select open={isOpen} onOpenChange={setIsOpen} value={value} required onValueChange={(next: string | null) => next && onChange(next)}>
                <SelectTrigger id={id} aria-labelledby={`${id}-label ${id}`} aria-invalid={error ? true : undefined} aria-describedby={error && `${id}-note`} className={`${controlSize} w-full data-[size=default]:h-9 max-sm:data-[size=default]:h-12`}>
                    {choices.find((choice) => choice.value === value)?.label ?? <span className="text-muted-foreground">{t('form.choose')}</span>}
                </SelectTrigger>
                <SelectContent alignItemWithTrigger={false} aria-label={label} heading={<PickerBar title={label} onClose={() => setIsOpen(false)} />}>
                    {choices.map((choice) => (
                        <SelectItem key={choice.value} value={choice.value} className="max-sm:min-h-12 max-sm:px-4 max-sm:text-base">
                            {choice.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            {error && <FieldError id={`${id}-note`}>{error}</FieldError>}
        </Field>
    );
}

type Option = { key: string; name: string };

function Options({ options, errors, max, onChange }: { options: Option[]; errors: Record<string, string>; max: number; onChange: (options: Option[]) => void }) {
    const t = useStrings();
    const id = useId();
    const nextKey = useRef(options.length);
    const byKey = new Map(options.map((option) => [option.key, option]));
    const { order, start } = useDragOrder(
        options.map(({ key }) => key),
        (keys) => onChange(keys.flatMap((key) => byKey.get(key) ?? [])),
    );
    const inputId = (key: string) => `${id}-${key}`;
    const focus = (key?: string) => key && focusSoon(`#${CSS.escape(inputId(key))}`);

    const add = () => {
        const key = String(nextKey.current++);

        onChange([...options, { key, name: '' }]);
        focus(key);
    };

    return (
        <Field role="group" aria-labelledby={`${id}-label`} data-invalid={errors.options ? true : undefined}>
            <span id={`${id}-label`} className="text-sm font-medium">
                <Required>{t('views.attribute_options')}</Required>
            </span>
            <div className="flex flex-col gap-2">
                {order.map((key) => {
                    const option = byKey.get(key);
                    const at = options.findIndex((other) => other.key === key);
                    const error = errors[`options.${at}.name`];

                    return (
                        option && (
                            <div key={key} data-drag-key={key} className="flex flex-col gap-1">
                                <div className="flex items-center gap-1">
                                    {options.length > 1 && (
                                        <span title={t('ui.move_option')} className="flex h-9 w-6 shrink-0 cursor-grab touch-none items-center justify-center text-muted-foreground max-sm:h-11 max-sm:w-8" onPointerDown={start(key)}>
                                            <GripVertical className="size-4" />
                                        </span>
                                    )}
                                    <Input
                                        id={inputId(key)}
                                        type="text"
                                        value={option.name}
                                        required
                                        maxLength={255}
                                        placeholder={t('views.attribute_option_placeholder')}
                                        aria-label={t('views.attribute_option_placeholder')}
                                        aria-invalid={error ? true : undefined}
                                        aria-describedby={error && `${inputId(key)}-note`}
                                        className={controlSize}
                                        onChange={(event) => onChange(options.map((other) => (other.key === key ? { key, name: event.target.value } : other)))}
                                    />
                                    {options.length > 1 && (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`${t('ui.delete_option')} ${option.name}`.trim()}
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
                                {error && <FieldError id={`${inputId(key)}-note`}>{error}</FieldError>}
                            </div>
                        )
                    );
                })}
                {options.length < max && (
                    <Button variant="ghost" className="self-start text-muted-foreground max-sm:h-11" onClick={add}>
                        <Plus />
                        {t('views.attribute_add_option')}
                    </Button>
                )}
            </div>
            {errors.options && <FieldError>{errors.options}</FieldError>}
        </Field>
    );
}
