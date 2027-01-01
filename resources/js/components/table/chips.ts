import type { Condition, Field, Option, Period, PeriodUnit, Rule, RuleValue } from './types';

export const ME = '@me';
const LOOKUP_KINDS = ['member', 'relation', 'record'];
const LIST_KINDS = ['choice', 'multi_choice', ...LOOKUP_KINDS];
const SHOWN_VALUES = 2;
const VALUE_BUDGET = 28;

export type Chip = { id: number; field: string; condition: string | null; value: RuleValue; display: string; labels: Record<string, Option> };

export type ChipContext = {
    viewerId: string;
    units: PeriodUnit[];
    fieldOf: (chip: Chip) => Field | undefined;
    conditionOf: (chip: Chip) => Condition | undefined;
};

let lastId = 0;

export const newChip = (field: string): Chip => ({ id: ++lastId, field, condition: null, value: null, display: '', labels: {} });

export const chipFrom = (rule: Rule): Chip => ({
    ...newChip(rule.field),
    condition: rule.condition,
    value: rule.value ?? null,
    display: rule.display ?? '',
    labels: Object.fromEntries((rule.labels ?? []).map((label) => [label.id, label])),
});

export const chipContext = (fields: Field[], units: PeriodUnit[], viewerId: string): ChipContext => {
    const fieldOf = (chip: Chip) => fields.find((field) => field.key === chip.field);

    return { viewerId, units, fieldOf, conditionOf: (chip) => fieldOf(chip)?.conditions.find((condition) => condition.value === chip.condition) };
};

const isPeriodComplete = (value: Period | null, needsAmount: boolean, units: PeriodUnit[]) => {
    const unit = units.find((candidate) => candidate.value === value?.unit);
    const amount = Number(value?.amount);

    return unit !== undefined && (!needsAmount || (String(value?.amount ?? '').trim() !== '' && Number.isInteger(amount) && amount >= 1 && amount <= unit.max));
};

export const isNumeric = (kind: Field['kind'] | undefined) => kind === 'number' || kind === 'inactivity';

const fits = (value: number, kind: Field['kind'] | undefined) => (kind === 'inactivity' ? Number.isInteger(value) && value >= 1 : kind !== 'number' || Number.isFinite(value));

export const isComplete = (chip: Chip, context: ChipContext): boolean => {
    const condition = context.conditionOf(chip);

    if (!condition?.takesValue) {
        return condition !== undefined;
    }

    if (condition.shape === 'period' || condition.shape === 'unit') {
        return isPeriodComplete(chip.value as Period | null, condition.shape === 'period', context.units);
    }

    if (typeof chip.value === 'string') {
        return chip.value.trim() !== '' && fits(Number(chip.value), context.fieldOf(chip)?.kind);
    }

    return Array.isArray(chip.value) ? chip.value.length > 0 : chip.value !== null;
};

export const toRule = (chip: Chip, context: ChipContext): Rule => {
    const rule = { field: chip.field, condition: chip.condition as string };
    const period = chip.value as Period;

    switch (context.conditionOf(chip)?.shape) {
        case 'none':
            return rule;
        case 'unit':
            return { ...rule, value: { unit: period.unit } };
        case 'period':
            return { ...rule, value: { amount: Number(period.amount), unit: period.unit } };
        default:
            return { ...rule, value: typeof chip.value === 'string' ? (isNumeric(context.fieldOf(chip)?.kind) ? Number(chip.value) : chip.value.trim()) : chip.value };
    }
};

export const sameRules = (a: Rule[], b: Rule[]) => {
    const text = (rules: Rule[]) => JSON.stringify(rules.map(({ field, condition, value }) => [field, condition, value && typeof value === 'object' && !Array.isArray(value) ? [value.amount, value.unit] : (value ?? null)]));

    return text(a) === text(b);
};

export const isListEditor = (chip: Chip, context: ChipContext) => context.conditionOf(chip)?.shape === 'list' && LIST_KINDS.includes(context.fieldOf(chip)?.kind ?? '');
export const isLookup = (chip: Chip, context: ChipContext) => isListEditor(chip, context) && LOOKUP_KINDS.includes(context.fieldOf(chip)?.kind ?? '');

export const labelFor = (chip: Chip, id: string, context: ChipContext) => context.fieldOf(chip)?.options.find((option) => option.id === id)?.label ?? chip.labels[id]?.label ?? id;

export const valueIds = (chip: Chip, context: ChipContext): string[] => {
    const ids = Array.isArray(chip.value) ? chip.value : [];

    return context.fieldOf(chip)?.kind === 'member' ? [...new Set(ids.map((id) => (id === context.viewerId ? ME : id)))] : ids;
};

export const summary = (chip: Chip, context: ChipContext) => {
    const labels = valueIds(chip, context).map((id) => labelFor(chip, id, context));
    const shown = labels.slice(0, SHOWN_VALUES).join(', ');

    return labels.length > SHOWN_VALUES ? `${shown} +${labels.length - SHOWN_VALUES}` : shown;
};

export const markedValues = (chip: Chip, context: ChipContext): { shown: Option[]; hidden: number } => {
    if (!isLookup(chip, context) || !isComplete(chip, context)) {
        return { shown: [], hidden: 0 };
    }

    const ids = valueIds(chip, context);
    const shown: Option[] = [];
    let used = 0;

    for (const id of ids) {
        const label = labelFor(chip, id, context);

        if (shown.length === SHOWN_VALUES || (shown.length > 0 && used + label.length > VALUE_BUDGET)) {
            break;
        }

        shown.push({ ...chip.labels[id], ...context.fieldOf(chip)?.options.find((option) => option.id === id), id, label });
        used += label.length;
    }

    return { shown, hidden: ids.length - shown.length };
};

export const optionColor = (option: Option) => (/^(#[0-9a-f]{3,8}|oklch\([0-9. %]+\))$/i.test(option.color ?? '') ? option.color : null);

export const chipLabel = (chip: Chip, context: ChipContext) =>
    [context.fieldOf(chip)?.label, context.conditionOf(chip)?.label, isComplete(chip, context) ? chip.display : ''].filter(Boolean).join(' ');
