import { Check } from 'lucide-react';
import { useEffect, useRef, useState, type KeyboardEvent } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { tellProblem } from '../../lib/toast';
import { PanelItem, PanelNote, PanelSearch } from '../Panel';
import { ME, isLookup, isListEditor, isNumeric, labelFor, optionColor, summary, valueIds, type Chip, type ChipContext } from './chips';
import { FilterMark } from './FilterMark';
import type { Option, Period, PeriodUnit } from './types';

const TYPING_DELAY = 300;
const SEARCH_THRESHOLD = 8;

type Props = {
    chip: Chip;
    context: ChipContext;
    label: string;
    optionsUrl: string;
    onChange: (patch: Partial<Chip>, now?: boolean) => void;
    onDone: () => void;
};

export function FilterValueEditor(props: Props) {
    const { chip, context, onDone } = props;
    const field = context.fieldOf(chip);
    const shape = context.conditionOf(chip)?.shape;

    if (!field) {
        return null;
    }

    if (isListEditor(chip, context)) {
        return <ListEditor {...props} />;
    }

    if (shape === 'unit') {
        return <UnitEditor {...props} />;
    }

    const done = (event: KeyboardEvent) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            onDone();
        }
    };

    if (shape === 'period') {
        return <PeriodEditor {...props} onKeyDown={done} />;
    }

    return field.kind === 'date' ? <DateEditor {...props} onKeyDown={done} /> : <TextEditor {...props} isNumber={isNumeric(field.kind)} countsDays={field.kind === 'inactivity'} onKeyDown={done} />;
}

type InputProps = Props & { onKeyDown: (event: KeyboardEvent) => void };

function TextEditor({ chip, label, isNumber, countsDays, onChange, onKeyDown }: InputProps & { isNumber: boolean; countsDays: boolean }) {
    const t = useStrings();

    return (
        <div className="flex gap-1.5 p-1">
            <Input
                type={isNumber ? 'number' : 'text'}
                min={countsDays ? 1 : undefined}
                step={isNumber && !countsDays ? 'any' : undefined}
                value={(chip.value as string | number | null) ?? ''}
                maxLength={255}
                className={cn(fieldLook, isNumber ? 'w-28' : 'w-56')}
                placeholder={t(isNumber ? 'filters.number_value' : 'filters.type_value')}
                aria-label={label}
                onChange={(event) => onChange({ value: event.target.value, display: event.target.value })}
                onKeyDown={onKeyDown}
            />
        </div>
    );
}

function DateEditor({ chip, label, onChange, onDone, onKeyDown }: InputProps) {
    const t = useStrings();
    const written = (value: string) => {
        const [year = 0, month = 1, day] = value.split('-').map(Number);

        return new Intl.DateTimeFormat(document.documentElement.lang || undefined, { dateStyle: 'medium' }).format(new Date(year, month - 1, day));
    };

    return (
        <div className="flex gap-1.5 p-1">
            <Input
                type="date"
                className={cn(fieldLook, 'w-40')}
                value={chip.value === '@today' ? '' : ((chip.value as string | null) ?? '')}
                aria-label={label}
                onChange={(event) => onChange({ value: event.target.value, display: event.target.value && written(event.target.value) })}
                onKeyDown={onKeyDown}
            />
            <Button
                variant="outline"
                className="max-sm:h-10 max-sm:text-base"
                onClick={() => {
                    onChange({ value: '@today', display: t('filters.today') }, true);
                    onDone();
                }}
            >
                {t('filters.today_shortcut')}
            </Button>
        </div>
    );
}

const periodText = (value: Period, units: PeriodUnit[]) => {
    const unit = units.find((candidate) => candidate.value === value.unit);

    return `${value.amount} ${Number(value.amount) === 1 ? unit?.singular : unit?.label}`;
};

function PeriodEditor({ chip, context, onChange, onKeyDown }: InputProps) {
    const t = useStrings();
    const value: Period = { amount: '', unit: 'days', ...(chip.value as Period | null) };
    const set = (patch: Partial<Period>) => {
        const next = { ...value, ...patch };

        onChange({ value: next, display: periodText(next, context.units) });
    };

    return (
        <div>
            <div className="flex gap-1.5 p-1">
                <Input
                    type="number"
                    className={cn(fieldLook, 'w-28')}
                    min={1}
                    step={1}
                    inputMode="numeric"
                    max={context.units.find((unit) => unit.value === value.unit)?.max}
                    value={value.amount ?? ''}
                    placeholder="1"
                    aria-label={t('filters.amount')}
                    onChange={(event) => set({ amount: event.target.value })}
                    onKeyDown={onKeyDown}
                />
                <NativeSelect aria-label={t('filters.unit')} className="max-sm:[&_select]:h-10 max-sm:[&_select]:text-base" value={value.unit} onChange={(event) => set({ unit: event.target.value })}>
                    {context.units.map((unit) => (
                        <NativeSelectOption key={unit.value} value={unit.value}>
                            {unit.label}
                        </NativeSelectOption>
                    ))}
                </NativeSelect>
            </div>
            <PanelNote className="pt-1.5 pb-0.5 text-xs">{t('filters.stays_relative')}</PanelNote>
        </div>
    );
}

function UnitEditor({ chip, context, label, onChange, onDone }: Props) {
    const t = useStrings();
    const chosen = (chip.value as Period | null)?.unit;

    return (
        <div>
            <div role="listbox" aria-label={label}>
                {context.units.map((unit) => (
                    <PanelItem
                        key={unit.value}
                        role="option"
                        isChosen={chosen === unit.value}
                        aria-selected={chosen === unit.value}
                        onClick={() => {
                            onChange({ value: { unit: unit.value }, display: unit.thisPeriod }, true);
                            onDone();
                        }}
                    >
                        {unit.thisPeriod}
                    </PanelItem>
                ))}
            </div>
            <PanelNote className="pt-1.5 pb-0.5 text-xs">{t('filters.stays_relative')}</PanelNote>
        </div>
    );
}

function ListEditor({ chip, context, label, optionsUrl, onChange, onDone }: Props) {
    const t = useStrings();
    const [find, setFind] = useState('');
    const [found, setFound] = useState<Option[]>([]);
    const [searching, setSearching] = useState(false);
    const [pinned, setPinned] = useState(() => valueIds(chip, context));
    const field = context.fieldOf(chip)!;
    const lookup = isLookup(chip, context);
    const isFirst = useRef(true);

    useEffect(() => {
        if (!lookup) {
            return;
        }

        const load = new AbortController();
        const wait = isFirst.current ? 0 : TYPING_DELAY;

        isFirst.current = false;
        setSearching(true);

        const timer = setTimeout(async () => {
            try {
                setFound(await request<Option[]>(`${optionsUrl}?${new URLSearchParams({ field: field.key, search: find.trim() })}`, { signal: load.signal }));
                setSearching(false);
            } catch (failure) {
                if (!load.signal.aborted) {
                    setFound([]);
                    setSearching(false);
                    tellProblem(failure);
                }
            }
        }, wait);

        return () => {
            clearTimeout(timer);
            load.abort();
        };
    }, [field.key, find, lookup, optionsUrl]);

    const checked = valueIds(chip, context);
    const matching = field.options.filter((option) => option.label.toLowerCase().includes(find.trim().toLowerCase()));
    const onTop = pinned.map((id): Option => ({ ...chip.labels[id], ...field.options.find((option) => option.id === id), id, label: labelFor(chip, id, context) }));
    const items = [...onTop, ...matching, ...(lookup ? found : [])]
        .filter((option, at, all) => all.findIndex((other) => other.id === option.id) === at)
        .sort((a, b) => Number(b.id === ME) - Number(a.id === ME));

    const toggle = (option: Option) => {
        const current = Array.isArray(chip.value) ? chip.value : [];
        const stored = option.id === ME && field.kind === 'member' ? [ME, context.viewerId] : [option.id];
        const next: Chip = {
            ...chip,
            labels: { ...chip.labels, [option.id]: option },
            value: stored.some((id) => current.includes(id)) ? current.filter((id) => !stored.includes(id)) : [...current, option.id],
        };

        onChange({ labels: next.labels, value: next.value, display: summary(next, context) });
    };

    return (
        <>
            {(lookup || field.options.length > SEARCH_THRESHOLD) && (
                <PanelSearch
                    label={t('filters.search_options')}
                    value={find}
                    maxLength={100}
                    className="max-sm:mt-0"
                    onSearch={(query) => {
                        setFind(query);
                        setPinned(checked);
                    }}
                    onEnter={onDone}
                />
            )}
            <div role="listbox" aria-multiselectable="true" aria-label={label} className="min-h-0 overflow-y-auto overscroll-contain">
                {items.map((option) => {
                    const isChecked = checked.includes(option.id);
                    const color = optionColor(option);

                    return (
                        <PanelItem key={option.id} role="option" aria-selected={isChecked} onClick={() => toggle(option)}>
                            <span className={cn('grid size-3.5 shrink-0 place-items-center rounded-[4px] ring-1 ring-gray-300 ring-inset dark:ring-gray-600', isChecked && 'bg-primary-600 ring-0 dark:bg-primary-500')}>
                                {isChecked && <Check className="size-2.5 stroke-3 text-white" />}
                            </span>
                            {color && <span className="size-2 shrink-0 rounded-full" style={{ backgroundColor: color }} />}
                            <FilterMark option={option} />
                            <span className="truncate">{option.label}</span>
                        </PanelItem>
                    );
                })}
                {items.length === 0 && !searching && <PanelNote>{t('filters.no_options')}</PanelNote>}
            </div>
        </>
    );
}

const fieldLook = 'h-8 bg-background max-sm:h-10 max-sm:w-full max-sm:text-base dark:bg-gray-900';
