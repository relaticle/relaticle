import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { useStrings } from '../../../lib/strings';
import { tellFailure } from '../../../lib/toast';
import { AddAddresses } from './AddAddresses';
import { AddressTable, SubdomainTick } from './AddressTable';
import { Nothing, Part } from './Part';
import type { HiddenAddress } from './types';
import { useSave } from './useSave';

const ONLY = ['blocklist'];

// The addresses and domains hidden in one mailbox.
export function Blocklist({ mailboxId, addresses }: { mailboxId: string; addresses: HiddenAddress[] }) {
    const t = useStrings();
    const text = (key: string) => t(`mailbox.blocklist.${key}`);
    const [isAdding, setIsAdding] = useState(false);
    const { save } = useSave(ONLY);
    const path = `mailboxes/${mailboxId}/blocklist`;
    const add = (
        <Button className="max-sm:h-11" onClick={() => setIsAdding(true)}>
            <Plus />
            {text('add')}
        </Button>
    );

    return (
        <Part heading={text('label')} description={text('hint')} action={addresses.length > 0 && add}>
            {addresses.length > 0 ? (
                <AddressTable<HiddenAddress>
                    label={text('label')}
                    heading={t('table.address')}
                    actions={t('table.actions')}
                    rows={addresses}
                    keyOf={({ id }) => id}
                    columns={[
                        { label: t('table.type'), cell: ({ type }) => type },
                        {
                            label: text('include_subdomains_column'),
                            isEmpty: ({ includesSubdomains }) => includesSubdomains === null,
                            cell: ({ id, address, includesSubdomains }) => (
                                <SubdomainTick
                                    address={address}
                                    label={text('include_subdomains_short')}
                                    isTicked={includesSubdomains === true}
                                    onTick={(isTicked) => void save(`${path}/${id}`, { method: 'PUT', body: { include_subdomains: isTicked } }).catch(tellFailure)}
                                />
                            ),
                        },
                        { label: t('table.added_by'), cell: ({ addedBy }) => addedBy },
                    ]}
                    onDelete={({ id }) => save(`${path}/${id}`, { method: 'DELETE' })}
                />
            ) : (
                <Nothing heading={text('empty_heading')} text={text('empty_description')}>
                    {add}
                </Nothing>
            )}
            {isAdding && <AddAddresses path={path} only={ONLY} words="mailbox.blocklist" onClose={() => setIsAdding(false)} />}
        </Part>
    );
}
