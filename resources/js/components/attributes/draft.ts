import { NEW_SETTING, settingBody } from '../autofill/AutofillFields';
import type { Setting } from '../autofill/types';
import { newOption, type Option } from './OptionList';
import type { AttributeFormData, AttributeType } from './types';

const DEFAULT_MAX = 5;

export type Row = Option & { id?: string; was?: string; color: string | null; section: string | null };

export type Draft = {
    type: string;
    name: string;
    description: string;
    hasColors: boolean;
    hasMany: boolean;
    max: string;
    isUnique: boolean;
    currency: string;
    display: string;
    decimals: string;
    isFilled: boolean;
    autofill: Setting;
    target: string;
    cardinality: string;
    linksMany: boolean;
    isSymmetric: boolean;
    pairedName: string;
    keepsFirst: boolean;
    // The plain options and the sorted ones, so a look at another type loses neither.
    options: Row[];
    statuses: Row[];
};

export const newRow = (section: string | null = null, name = ''): Row => ({ ...newOption(name), color: null, section });

const digitsOf = (currency: string) => new Intl.NumberFormat('en-US', { style: 'currency', currency }).resolvedOptions().maximumFractionDigits ?? 2;

export const moneyOf = (currency: string, decimals: AttributeFormData['decimals']) => {
    const digits = String(digitsOf(currency));

    return { currency, decimals: decimals.some(({ value }) => value === digits) ? digits : '2' };
};

export const sample = (currency: string, digits: number) =>
    new Intl.NumberFormat('en-US', { style: 'currency', currency, minimumFractionDigits: digits, maximumFractionDigits: digits }).format(digits === 0 ? 1200 : 1200.5);

export function draftOf({ saved, types, entities, cardinalities, currency, decimals, sections }: AttributeFormData): Draft {
    const type = types[0]!;
    const rows = saved?.options.map(({ id, name, color, section }) => ({ key: id, id, was: name, name, color, section })) ?? [];
    const { enabled = false, ...autofill } = saved?.autofill ?? {};

    return {
        type: type.value,
        name: saved?.name ?? '',
        description: saved?.description ?? '',
        hasColors: saved?.hasColors ?? false,
        hasMany: saved?.hasMany ?? false,
        max: String(saved?.max ?? DEFAULT_MAX),
        isUnique: saved?.isUnique ?? false,
        ...(saved ? { currency: saved.currency.code, decimals: String(saved.currency.decimals) } : moneyOf(currency, decimals)),
        display: saved?.currency.display ?? 'symbol',
        isFilled: enabled,
        autofill: { ...NEW_SETTING, ...autofill },
        target: saved?.link?.target ?? entities[0]?.value ?? '',
        cardinality: saved?.link?.cardinality ?? cardinalities.find(({ value }) => value === 'many_to_one')?.value ?? '',
        linksMany: saved?.link?.hasMany ?? false,
        isSymmetric: saved?.link?.isSymmetric ?? false,
        pairedName: saved?.link?.pairedName ?? '',
        keepsFirst: false,
        options: saved ? rows : [newRow()],
        statuses: saved ? rows : sections.flatMap(({ value, first }) => (first ? [newRow(value, first)] : [])),
    };
}

// The options in the order they are sent. One without a section comes last.
export const sentRows = ({ options, statuses }: Draft, { hasOptions, hasSections }: AttributeType, sections: AttributeFormData['sections']) => {
    if (!hasOptions) {
        return [];
    }

    return hasSections ? [...sections.map(({ value }) => value), null].flatMap((section) => statuses.filter((row) => row.section === section)) : options;
};

// Choosing it unlinks records.
export const isNarrower = ({ cardinality, linksMany }: Draft, { isPaired }: AttributeType, link: { narrowing: string[]; hasMany: boolean } | null | undefined) =>
    Boolean(link && (isPaired ? link.narrowing.includes(cardinality) : link.hasMany && !linksMany));

// Only what the type has. The server refuses the rest.
export function bodyOf(draft: Draft, type: AttributeType, { saved, autofill, sections }: AttributeFormData) {
    const types = autofill.types.filter(({ value }) => type.autofill.includes(value));
    const takesMany = type.hasMany && !type.isLink;
    const isOpen = !saved?.isSystem;

    return {
        ...(!saved && { type: draft.type }),
        ...(isOpen && { name: draft.name }),
        settings: {
            description: draft.description,
            ...(type.hasColors && { enable_option_colors: draft.hasColors }),
            ...(takesMany && { allow_multiple: draft.hasMany }),
            ...(takesMany && draft.hasMany && { max_values: Number(draft.max) }),
            ...(type.hasUnique && isOpen && { unique_per_entity_type: draft.isUnique }),
            additional: {
                ...(type.isMoney && { currency_code: draft.currency, display_type: draft.display, decimal_places: Number(draft.decimals) }),
                ...(types.length > 0 && { autofill: draft.isFilled ? { enabled: true, ...settingBody(draft.autofill, types) } : { enabled: false } }),
            },
        },
        ...(type.isLink && {
            relationship: {
                ...(!saved && { target_entity_type: draft.target }),
                ...(type.isPaired ? { cardinality: draft.cardinality } : { allow_multiple: draft.linksMany }),
                ...(type.isPaired && !saved && { is_symmetric: draft.isSymmetric, paired_field_name: draft.isSymmetric ? null : draft.pairedName }),
                ...(isNarrower(draft, type, saved?.link) && { keep_first: draft.keepsFirst }),
            },
        }),
        ...(type.hasOptions && {
            options: sentRows(draft, type, sections).map(({ id, was, name, color, section }) => ({
                ...(id !== undefined && { id, was }),
                name,
                settings: { ...(type.hasColors && draft.hasColors && { color }), ...(type.hasSections && { category: section }) },
            })),
        }),
    };
}
