import { Check, Search } from 'lucide-react';
import { useEffect, useRef, useState, type KeyboardEvent } from 'react';
import { useStrings } from '../../lib/strings';
import { ME, isLookup, isListEditor, labelFor, optionColor, summary, valueIds, type Chip, type ChipContext } from './chips';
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

    return field.kind === 'date' ? <DateEditor {...props} onKeyDown={done} /> : <TextEditor {...props} isNumber={field.kind === 'number'} onKeyDown={done} />;
}

type InputProps = Props & { onKeyDown: (event: KeyboardEvent) => void };

function TextEditor({ chip, label, isNumber, onChange, onKeyDown }: InputProps & { isNumber: boolean }) {
    const t = useStrings();

    return (
        <div className="fi-filter-editor">
            <input
                type={isNumber ? 'number' : 'text'}
                step={isNumber ? 'any' : undefined}
                value={(chip.value as string | number | null) ?? ''}
                maxLength={255}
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
        <div className="fi-filter-editor">
            <input
                type="date"
                value={chip.value === '@today' ? '' : ((chip.value as string | null) ?? '')}
                aria-label={label}
                onChange={(event) => onChange({ value: event.target.value, display: event.target.value && written(event.target.value) })}
                onKeyDown={onKeyDown}
            />
            <button
                type="button"
                className="fi-filter-today"
                onClick={() => {
                    onChange({ value: '@today', display: t('filters.today') }, true);
                    onDone();
                }}
            >
                {t('filters.today_shortcut')}
            </button>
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
            <div className="fi-filter-editor">
                <input
                    type="number"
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
                <select aria-label={t('filters.unit')} value={value.unit} onChange={(event) => set({ unit: event.target.value })}>
                    {context.units.map((unit) => (
                        <option key={unit.value} value={unit.value}>
                            {unit.label}
                        </option>
                    ))}
                </select>
            </div>
            <p className="fi-filter-hint">{t('filters.stays_relative')}</p>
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
                    <button
                        key={unit.value}
                        type="button"
                        role="option"
                        className="fi-filter-item"
                        data-pop-item
                        aria-selected={chosen === unit.value}
                        onClick={() => {
                            onChange({ value: { unit: unit.value }, display: unit.thisPeriod }, true);
                            onDone();
                        }}
                    >
                        <span>{unit.thisPeriod}</span>
                        {chosen === unit.value && <Check className="fi-menu-check fi-icon fi-size-md" />}
                    </button>
                ))}
            </div>
            <p className="fi-filter-hint">{t('filters.stays_relative')}</p>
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

        const request = new AbortController();
        const wait = isFirst.current ? 0 : TYPING_DELAY;

        isFirst.current = false;
        setSearching(true);

        const timer = setTimeout(async () => {
            try {
                const response = await fetch(`${optionsUrl}?${new URLSearchParams({ field: field.key, search: find.trim() })}`, { headers: { Accept: 'application/json' }, signal: request.signal });

                setFound(response.ok ? ((await response.json()) as Option[]) : []);
                setSearching(false);
            } catch {
                if (!request.signal.aborted) {
                    setSearching(false);
                }
            }
        }, wait);

        return () => {
            clearTimeout(timer);
            request.abort();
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
        <div className="fi-filter-searchable">
            {(lookup || field.options.length > SEARCH_THRESHOLD) && (
                <label className="fi-filter-find">
                    <Search className="fi-icon fi-size-md" />
                    <input
                        type="search"
                        value={find}
                        maxLength={100}
                        placeholder={t('filters.search_options')}
                        aria-label={t('filters.search_options')}
                        onChange={(event) => {
                            setFind(event.target.value);
                            setPinned(checked);
                        }}
                        onKeyDown={(event) => {
                            if (event.key === 'Enter') {
                                event.preventDefault();
                                onDone();
                            }
                        }}
                    />
                </label>
            )}
            <div className="fi-filter-options" role="listbox" aria-multiselectable="true" aria-label={label}>
                {items.map((option) => {
                    const isChecked = checked.includes(option.id);
                    const color = optionColor(option);

                    return (
                        <button key={option.id} type="button" role="option" className="fi-filter-item" data-pop-item aria-selected={isChecked} onClick={() => toggle(option)}>
                            <span className={`fi-filter-box${isChecked ? ' fi-on' : ''}`}>{isChecked && <Check className="fi-icon fi-size-md" />}</span>
                            {color && <span className="fi-filter-dot" style={{ '--option-color': color } as React.CSSProperties} />}
                            <FilterMark option={option} />
                            <span className="fi-filter-label">{option.label}</span>
                        </button>
                    );
                })}
                {items.length === 0 && !searching && <p className="fi-menu-empty">{t('filters.no_options')}</p>}
            </div>
        </div>
    );
}
