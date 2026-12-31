import type { Strings } from '../../lib/strings';
import type { Setting, Settings } from '../autofill/types';

type Words = { value: string; label: string };

// What a type can do. A type that is out of use only has its name.
export type AttributeType = Words & {
    icon?: string;
    hasColors?: boolean;
    hasMany?: boolean;
    hasUnique?: boolean;
    hasOptions?: boolean;
    needsOptions?: boolean;
    hasSections?: boolean;
    isLink?: boolean;
    isPaired?: boolean;
    isMoney: boolean;
    autofill: string[];
};

// A record type, as it stands alone and as it stands in a sentence.
export type Entity = Words & { title: string; icon: string; one: string; many: string };

export type Link = { target: string; cardinality: string; hasMany: boolean; isSymmetric: boolean; pairedName: string; narrowing: string[] };

export type SavedAttribute = {
    id: string;
    name: string;
    isSystem: boolean;
    description: string;
    hasColors: boolean;
    hasMany: boolean;
    max: number;
    isUnique: boolean;
    currency: { code: string; display: string; decimals: number };
    autofill: Setting & { enabled: boolean };
    link: Link | null;
    options: { id: string; name: string; color: string | null; section: string | null }[];
};

export type AttributeFormData = {
    saved: SavedAttribute | null;
    types: AttributeType[];
    autofill: Omit<Settings, 'setting'>;
    source: string;
    entities: Entity[];
    cardinalities: (Words & { isEven: boolean })[];
    currencies: Words[];
    decimals: Words[];
    currency: string;
    colors: Words[];
    // `first` is the option a new status starts with.
    sections: (Words & { hint: string; icon: string; first: string | null })[];
    limits: { name: number; options: number; description: number };
    strings: Strings & { heading: string; submit: string };
};
