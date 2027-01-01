import { X } from 'lucide-react';
import { useMemo } from 'react';
import type { Addressee, ComposerClient } from '../../lib/composer';
import { useStrings } from '../../lib/strings';
import { AddresseeField, Avatar } from './AddresseeField';

const ADDRESS = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

const same = (one: string | undefined, other: string) => one?.toLowerCase() === other.toLowerCase();

// People and companies first, then addresses this member wrote to that belong to nobody here.
export function useAddressees({ people, suggestions, personIcon }: ComposerClient) {
    return useMemo(() => {
        const plain = (email: string): Addressee => ({ type: 'email', id: email, label: email, description: null, email, avatarUrl: null, iconPath: personIcon, circular: true });

        return {
            all: [...people, ...suggestions.filter((address) => !people.some(({ email }) => same(email, address))).map(plain)],
            of: (address: string) => people.find(({ email }) => same(email, address)) ?? plain(address),
        };
    }, [people, suggestions, personIcon]);
}

type Props = { label: string; value: string[]; addressees: ReturnType<typeof useAddressees>; onChange: (value: string[]) => void };

export function Recipients({ label, value, addressees, onChange }: Props) {
    const t = useStrings();
    const emailsOf = ({ email, emails = [] }: Addressee) => (email === undefined ? emails : [email]);
    const add = (emails: string[]) => onChange([...new Set([...value, ...emails])]);

    const type = (text: string) => {
        const email = addressees.all.flatMap(emailsOf).find((known) => same(known, text)) ?? (ADDRESS.test(text) ? text : null);

        if (email !== null) {
            add([email]);
        }

        return email !== null;
    };

    return (
        <div className="flex min-h-10 min-w-0 flex-wrap content-start items-center gap-2 py-2 max-sm:gap-1">
            {value.map((address) => {
                const addressee = addressees.of(address);

                return (
                    <span
                        key={address}
                        title={addressee.label === address ? address : `${addressee.label} · ${address}`}
                        className="ei-recipient-chip inline-flex max-w-48 items-center gap-1 rounded-full bg-gray-100 p-0.5 text-[11px]/4 font-medium text-gray-800 ring-1 ring-gray-950/5 max-sm:max-w-full dark:bg-white/10 dark:text-gray-200 dark:ring-white/10"
                    >
                        <Avatar of={addressee} className="size-4" />
                        <span className="min-w-0 truncate">{addressee.label}</span>
                        <button
                            type="button"
                            aria-label={`${t('composer.actions.remove_recipient')}: ${address}`}
                            className="touch-target relative shrink-0 rounded-full p-px text-gray-400 transition hover:bg-gray-950/5 hover:text-gray-700 dark:hover:bg-white/10 dark:hover:text-gray-200"
                            onClick={() => onChange(value.filter((other) => other !== address))}
                        >
                            <X className="size-2.5" />
                        </button>
                    </span>
                );
            })}
            <AddresseeField
                label={label}
                addressees={addressees.all}
                isTaken={(addressee) => emailsOf(addressee).every((email) => value.includes(email))}
                className="h-6 min-w-16 flex-1 leading-6 max-sm:h-8 max-sm:min-w-4 max-sm:text-base sm:min-w-32"
                onPick={(addressee) => add(emailsOf(addressee))}
                onType={type}
                onErase={() => onChange(value.slice(0, -1))}
            />
        </div>
    );
}
