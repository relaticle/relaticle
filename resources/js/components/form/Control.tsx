import { Suspense } from 'react';
import { cn } from 'cn';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { InputGroup, InputGroupAddon, InputGroupInput, InputGroupText } from '@/components/ui/input-group';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { CheckboxListControl, MultiSelectControl, RadioControl, SelectControl, ToggleButtonsControl } from './ChoiceControl';
import { DateControl } from './DateControl';
import { PhoneListControl, TagsControl, TextListControl } from './ListControl';
import { controlSize } from './Picker';
import { RecordPicker } from './RecordPicker';
import { part } from '../../lib/part';
import type { FormEntity } from '../../lib/record-form';
import type { ControlProps, Country, FormField, FormOption } from './types';

const RichText = part(() => import('./RichText'));

const SPANS: Record<number, string> = { 2: 'sm:col-span-2', 3: 'sm:col-span-3', 4: 'sm:col-span-4' };
const SWITCHES = ['toggle', 'checkbox'];

export type FormContext = {
    urls: { options: string; conflicts: string; images: string };
    record?: string;
    countries: Country[];
    onConfirm: (id: string) => void;
    onCreate?: (entity: FormEntity, take: (record: FormOption) => void) => void;
    onUploading: (change: 1 | -1) => void;
};

type Props = { id: string; field: FormField; value: unknown; errors: Record<string, string>; context: FormContext; isLabelHidden?: boolean; onChange: (value: unknown) => void };

export const errorOf = (field: FormField, errors: Record<string, string>) => errors[field.name] ?? Object.entries(errors).find(([name]) => name.startsWith(`${field.name}.`))?.[1];

export function FormControl({ id, field, value, errors, context, isLabelHidden = false, onChange }: Props) {
    const error = errorOf(field, errors);
    const isSwitch = SWITCHES.includes(field.type);

    return (
        <Field data-invalid={error ? true : undefined} data-disabled={field.readOnly || undefined} className={cn('min-w-0 content-start', SPANS[field.span ?? 6] ?? 'sm:col-span-6', field.document && 'flex-1')}>
            <div className={cn('flex flex-col gap-2', field.document && 'flex-1', isSwitch && 'items-start max-sm:min-h-12 max-sm:flex-row max-sm:items-center max-sm:justify-between')}>
                <FieldLabel id={`${id}-label`} htmlFor={id} className={cn('text-foreground', isSwitch && 'max-sm:flex-1', isLabelHidden && 'sr-only')}>
                    <span>
                        {field.label}
                        {field.required && (
                            <sup aria-hidden="true" className="text-destructive">
                                *
                            </sup>
                        )}
                    </span>
                </FieldLabel>
                {draw({ id, field, error, errors, value, onChange }, context)}
            </div>
            {error && <FieldError id={`${id}-error`}>{error}</FieldError>}
        </Field>
    );
}

// The server pairs each field type with the shape of its value, which no type here can follow.
function draw(props: ControlProps<any>, context: FormContext) {
    const { id, field, error, value, onChange } = props;
    const described = { id, disabled: field.readOnly, 'aria-invalid': error ? (true as const) : undefined, 'aria-describedby': error && `${id}-error` };
    const text: string | number = value ?? '';

    switch (field.type) {
        case 'members':
            return field.multiple ? <MultiSelectControl {...props} /> : <SelectControl {...props} />;
        case 'records':
            return field.multiple ? <RecordPicker {...props} {...context} /> : <RecordPicker {...props} {...context} value={value ? [value] : []} onChange={([record]) => onChange(record ?? null)} />;
        case 'record':
        case 'relationship':
            return <RecordPicker {...props} {...context} />;
        case 'select':
        case 'status':
            return <SelectControl {...props} />;
        case 'multi-select':
            return <MultiSelectControl {...props} />;
        case 'checkbox-list':
            return <CheckboxListControl {...props} />;
        case 'radio':
            return <RadioControl {...props} />;
        case 'toggle-buttons':
            return <ToggleButtonsControl {...props} />;
        case 'tags-input':
            return <TagsControl {...props} />;
        case 'email':
        case 'link':
        case 'domain':
            return <TextListControl {...props} />;
        case 'phone':
            return <PhoneListControl {...props} countries={context.countries} />;
        case 'date':
        case 'date-time':
            return <DateControl {...props} hasTime={field.type === 'date-time'} />;
        case 'toggle':
            return <Switch {...described} aria-labelledby={`${id}-label`} checked={value === true} onCheckedChange={onChange} />;
        case 'checkbox':
            return <Checkbox {...described} aria-labelledby={`${id}-label`} checked={value === true} className="max-sm:size-5" onCheckedChange={onChange} />;
        case 'textarea':
            return <Textarea {...described} value={text} maxLength={field.maxLength} rows={3} className="max-sm:text-base" onChange={(event) => onChange(event.target.value)} />;
        case 'rich-editor':
            return (
                <Suspense fallback={<div aria-hidden="true" className="min-h-40 rounded-xl bg-(--surface-input-bg)" />}>
                    <RichText {...props} imagesUrl={context.urls.images} onUploading={context.onUploading} />
                </Suspense>
            );
        case 'number':
        case 'currency':
            return (
                <InputGroup className="h-9 max-sm:h-12">
                    {field.prefix && (
                        <InputGroupAddon>
                            <InputGroupText>{field.prefix}</InputGroupText>
                        </InputGroupAddon>
                    )}
                    <InputGroupInput {...described} type="number" step="any" inputMode="decimal" value={text} className="max-sm:text-base" onChange={(event) => onChange(event.target.value === '' ? null : event.target.value)} />
                </InputGroup>
            );
        case 'color-picker':
            return (
                <InputGroup className="h-9 max-sm:h-12">
                    <InputGroupInput {...described} value={text} placeholder="#000000" className="max-sm:text-base" onChange={(event) => onChange(event.target.value)} />
                    <InputGroupAddon align="inline-end">
                        <input type="color" aria-label={field.label} value={/^#[0-9a-f]{6}$/i.test(String(text)) ? String(text) : '#000000'} disabled={field.readOnly} className="size-6 cursor-pointer rounded-md max-sm:size-9" onChange={(event) => onChange(event.target.value)} />
                    </InputGroupAddon>
                </InputGroup>
            );
        default:
            return <Input {...described} type="text" value={text} required={field.required} maxLength={field.maxLength} placeholder={field.placeholder} className={controlSize} onChange={(event) => onChange(event.target.value)} />;
    }
}
