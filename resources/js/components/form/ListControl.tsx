import { Plus, X } from 'lucide-react';
import { useState, type KeyboardEvent, type ReactNode } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { controlSize, OptionLabel, Picker } from './Picker';
import type { ControlProps, Country, FormOption, PhoneNumber } from './types';

const INPUTS: Record<string, { type: string; inputMode: 'email' | 'url' }> = {
    email: { type: 'text', inputMode: 'email' },
    link: { type: 'text', inputMode: 'url' },
    domain: { type: 'text', inputMode: 'url' },
};

type RowsProps<Value> = Pick<ControlProps<Value[]>, 'id' | 'field' | 'errors' | 'onChange'> & {
    rows: Value[];
    blank: Value;
    nameOf: (row: Value) => string;
    draw: (row: Value, change: (row: Value) => void, attributes: { id: string; 'aria-label'?: string; 'aria-invalid'?: true }) => ReactNode;
};

// One line per value. An empty list still shows one line, so there is always a place to type.
function Rows<Value>({ id, field, errors, rows, blank, nameOf, draw, onChange }: RowsProps<Value>) {
    const t = useStrings();
    const shown = rows.length > 0 ? rows : [blank];
    const canAdd = !field.readOnly && shown.length < (field.max ?? 1) && shown.every((row) => nameOf(row) !== '');

    return (
        <div className="flex flex-col gap-2">
            {shown.map((row, index) => (
                <div key={index} className="flex items-center gap-1">
                    {draw(row, (changed) => onChange(shown.map((other, position) => (position === index ? changed : other))), {
                        id: index === 0 ? id : `${id}-${index}`,
                        'aria-label': index === 0 ? undefined : field.label,
                        'aria-invalid': errors[field.name] || errors[`${field.name}.${index}`] ? true : undefined,
                    })}
                    {shown.length > 1 && !field.readOnly && (
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label={t('form.delete', { value: nameOf(row) })}
                            className="text-muted-foreground max-sm:size-11"
                            onClick={() => {
                                onChange(shown.filter((_, position) => position !== index));
                                focusSoon(`#${CSS.escape(id)}`);
                            }}
                        >
                            <X />
                        </Button>
                    )}
                </div>
            ))}
            {canAdd && (
                <Button
                    variant="ghost"
                    className="self-start text-muted-foreground max-sm:h-11"
                    onClick={() => {
                        onChange([...shown, blank]);
                        focusSoon(`#${CSS.escape(`${id}-${shown.length}`)}`);
                    }}
                >
                    <Plus />
                    {t('form.add')}
                </Button>
            )}
        </div>
    );
}

export function TextListControl({ value, field, ...props }: ControlProps<string[]>) {
    return (
        <Rows
            {...props}
            field={field}
            rows={value}
            blank=""
            nameOf={(row) => row}
            draw={(row, change, attributes) => (
                <Input {...attributes} {...INPUTS[field.type]} value={row} placeholder={field.placeholder} disabled={field.readOnly} autoCapitalize="off" spellCheck={false} className={controlSize} onChange={(event) => change(event.target.value)} />
            )}
        />
    );
}

export function PhoneListControl({ value, field, countries, ...props }: ControlProps<PhoneNumber[]> & { countries: Country[] }) {
    const t = useStrings();
    const options: FormOption[] = countries.map(({ code, label, calling }) => ({ id: code, label: `${label} (${calling})` }));

    return (
        <Rows
            {...props}
            field={field}
            rows={value}
            blank={{ country: value.at(-1)?.country ?? localCountry(countries), number: '' }}
            nameOf={(row) => row.number}
            draw={(row, change, attributes) => (
                <div className="flex min-w-0 flex-1 flex-wrap gap-1">
                    <Picker
                        id={`${attributes.id}-country`}
                        label={t('form.country')}
                        options={options}
                        chosen={options.filter((option) => option.id === row.country)}
                        placeholder={t('form.country')}
                        searchLabel={t('form.search_country')}
                        canClear={false}
                        disabled={field.readOnly}
                        className="w-28 shrink-0"
                        trigger={
                            <span id={`${attributes.id}-country-label`} className="truncate">
                                <span className="sr-only">{t('form.country')} </span>
                                {row.country} {countries.find((country) => country.code === row.country)?.calling}
                            </span>
                        }
                        onChange={([country]) => country && change({ ...row, country: country.id })}
                    />
                    <Input {...attributes} type="tel" value={row.number} placeholder={field.placeholder} disabled={field.readOnly} className={cn(controlSize, 'w-auto min-w-36 flex-1')} onChange={(event) => change({ ...row, number: event.target.value })} />
                </div>
            )}
        />
    );
}

const localCountry = (countries: Country[]) => {
    const region = navigator.language.split('-')[1]?.toUpperCase();

    return countries.some((country) => country.code === region) ? region! : 'US';
};

export function TagsControl({ id, field, value, error, onChange }: ControlProps<string[]>) {
    const t = useStrings();
    const [draft, setDraft] = useState('');
    const listId = `${id}-suggestions`;

    const add = (text: string) => {
        const tag = text.trim();

        setDraft('');

        if (tag !== '' && !value.includes(tag)) {
            onChange([...value, tag]);
        }
    };

    const typed = (event: KeyboardEvent) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            add(draft);
        } else if (event.key === 'Backspace' && draft === '' && value.length > 0) {
            onChange(value.slice(0, -1));
        }
    };

    return (
        <div className="flex flex-col gap-2">
            <Input
                id={id}
                value={draft}
                list={listId}
                placeholder={field.placeholder ?? t('form.new_tag')}
                disabled={field.readOnly}
                aria-invalid={error ? true : undefined}
                className={controlSize}
                // The comma is read from the text, because the keyboard of an Android phone does not name its keys.
                onChange={({ target: { value: text } }) => (text.endsWith(',') ? add(text.slice(0, -1)) : setDraft(text))}
                onKeyDown={typed}
                onBlur={() => add(draft)}
            />
            <datalist id={listId}>
                {field.options?.map((option) => (
                    <option key={option.id} value={option.label} />
                ))}
            </datalist>
            {value.length > 0 && (
                <ul className="flex flex-wrap gap-1.5">
                    {value.map((tag) => (
                        <li key={tag} className="flex h-6 items-center gap-1 rounded-md bg-muted pl-2 text-sm max-sm:h-9">
                            <OptionLabel option={field.options?.find((option) => option.label === tag) ?? { id: tag, label: tag }} />
                            {!field.readOnly && (
                                <Button variant="ghost" size="icon-xs" aria-label={t('form.delete', { value: tag })} className={cn('text-muted-foreground max-sm:size-9')} onClick={() => onChange(value.filter((other) => other !== tag))}>
                                    <X />
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
