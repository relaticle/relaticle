import type { Trail } from '../../PageHeading';
import type { Tone } from '../../ToneBadge';
import type { MailProvider } from '../ConnectButtons';
import type { Level } from '../types';

export type SectionLink = { label: string; icon: string; url: string; isActive: boolean };

export type Mailbox = {
    id: string;
    email: string;
    icon: string;
    capabilities: string;
    isDefault: boolean;
    // Something is on its way, so the page looks again.
    isSyncing: boolean;
    progress: { percent: number | null; text: string; shows: boolean } | null;
    status: { label: string; tone: Tone; isFine: boolean; hint: string | null };
    cannotSend: string | null;
    urls: { settings: string; reconnect: string };
};

export type Signature = { id: string; name: string; html: string; isDefault: boolean; mailbox: string | null };

export type MailboxSettings = { sharing_tier: string; sync_inbox: boolean; sync_sent: boolean; hourly_send_limit: string; daily_send_limit: string };

// `includesSubdomains` is empty for an address, which has none.
export type HiddenAddress = { id: string; address: string; type: string; includesSubdomains: boolean | null; addedBy: string };

export type VisibilityRow = {
    key: string;
    // Empty for the rows that protect the members themselves, which nobody can change.
    id: string | null;
    address: string;
    includesSubdomains: boolean | null;
    enforcement: string;
    updated: string | null;
    addedBy: string;
};

type Shared = { accounts: Trail };

export type MailboxesPage = Shared & { sections: SectionLink[]; mailboxes: Mailbox[]; connect: MailProvider[] | null; limit: { message: string; upgradeUrl: string | null } | null };

export type MailboxPage = Shared & {
    mailbox: Mailbox;
    settings: MailboxSettings;
    levels: Level[];
    confirmation: { heading: string; phrase: string; label: string; levels: Record<string, { description: string; asksForPhrase: boolean }> };
    blocklist: HiddenAddress[];
    signatures: Signature[];
    tabIcons: Record<'general' | 'blocklist' | 'signatures', string>;
};

type PrivacyTab = Shared & { sections: SectionLink[]; title: string };
export type VisibilityPage = PrivacyTab & { visibility: { rows: VisibilityRow[]; hasOwn: boolean }; enforcements: { value: string; label: string; description: string }[] };
export type RecordCreationPage = PrivacyTab & { creation: { mode: string; createsCompanies: boolean }; modes: Level[]; companyIcon: string };

export type SignaturesPage = Shared & { signatures: Signature[]; mailboxes: { value: string; label: string }[] };
