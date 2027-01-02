import type { FormEntity } from '../../lib/record-form';

// An `icon` stands in a tile, as a record's does, and a `glyph` on its own.
export type FormOption = { id: string; label: string; color?: string | null; image?: string | null; icon?: string | null; glyph?: string | null; circular?: boolean; group?: string; hint?: string | null; url?: string | null; title?: string | null };
export type Creates = { entity: FormEntity; label: string };
export type Country = { code: string; label: string; calling: string };
export type PhoneNumber = { country: string; number: string };

export type FormField = {
    name: string;
    label: string;
    type: string;
    span?: number;
    required?: boolean;
    readOnly?: boolean;
    placeholder?: string;
    maxLength?: number;
    max?: number;
    multiple?: boolean;
    prefix?: string;
    decimals?: number;
    options?: FormOption[];
    targets?: string[];
    asksBeforeMoving?: string | null;
    // The record type the picker can make on the spot.
    creates?: Creates | null;
    checklists?: boolean;
    document?: boolean;
};

export type FormValues = Record<string, unknown>;
export type RecordFormData = {
    // Without `submit` the member may only read the record.
    text: { heading: string; submit?: string; submitAnother?: string; saved?: string };
    fields: FormField[];
    values: FormValues & { custom_attributes: FormValues };
    originals: Record<string, string>;
    countries: Country[];
};

export type ControlProps<Value> = {
    id: string;
    field: FormField;
    value: Value;
    error?: string;
    errors: Record<string, string>;
    onChange: (value: Value) => void;
    // Given where the value is edited in place. The list then opens at once, and this hears when it closes.
    onShut?: (isCancelled: boolean) => void;
};
