import type { Strings } from './strings';

type Price = { rate: string; amount: string };

export type UpgradeOffer = {
    url: string;
    trialNotice: string | null;
    plans: { name: string; label: string; tagline: string; save: string; lineItem: string; credits: string; yearly: Price; monthly: Price }[];
    words: Strings;
};
