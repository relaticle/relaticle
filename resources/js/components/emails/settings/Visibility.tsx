import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { useStrings } from '../../../lib/strings';
import { tellFailure } from '../../../lib/toast';
import { SearchBox } from '../../record/listing';
import { AddAddresses } from './AddAddresses';
import { AddressTable, SubdomainTick } from './AddressTable';
import { EnforcementPicker } from './EnforcementPicker';
import { Part } from './Part';
import type { VisibilityPage, VisibilityRow } from './types';
import { useSave } from './useSave';

const ONLY = ['visibility'];

type Props = { visibility: VisibilityPage['visibility']; levels: VisibilityPage['enforcements'] };

// The addresses and domains hidden everywhere in the workspace.
export function Visibility({ visibility: { rows, hasOwn }, levels }: Props) {
    const t = useStrings();
    const text = (key: string) => t(`privacy.visibility.${key}`);
    const [search, setSearch] = useState('');
    const [isAdding, setIsAdding] = useState(false);
    const { save } = useSave(ONLY);
    const needle = search.trim().toLowerCase();
    const change = ({ id }: VisibilityRow, body: object) => void save(`email-visibility/${id}`, { method: 'PUT', body }).catch(tellFailure);

    return (
        <Part
            heading={text('heading')}
            description={text('description')}
            action={
                <Button className="max-sm:h-11" onClick={() => setIsAdding(true)}>
                    <Plus />
                    {text('add')}
                </Button>
            }
        >
            <SearchBox placeholder={text('search_placeholder')} className="h-9 w-full max-sm:flex-none" onSearch={setSearch} />
            <AddressTable<VisibilityRow>
                label={text('heading')}
                heading={text('table.address')}
                actions={text('table.actions')}
                rows={rows.filter(({ address }) => address.toLowerCase().includes(needle))}
                keyOf={({ key }) => key}
                isFixed={({ id }) => id === null}
                columns={[
                    {
                        label: text('table.subdomains'),
                        isEmpty: ({ includesSubdomains }) => includesSubdomains === null,
                        cell: (row) => <SubdomainTick address={row.address} label={text('include_subdomains_short')} isTicked={row.includesSubdomains === true} onTick={(isTicked) => change(row, { include_subdomains: isTicked })} />,
                    },
                    {
                        label: text('table.enforcement'),
                        cell: (row) =>
                            row.id === null ? (
                                <span className="text-gray-950 dark:text-white">{levels.find(({ value }) => value === row.enforcement)?.label}</span>
                            ) : (
                                <EnforcementPicker label={text('table.enforcement')} address={row.address} value={row.enforcement} levels={levels} onChange={(enforcement) => change(row, { enforcement })} />
                            ),
                    },
                    { label: text('table.updated'), isEmpty: ({ updated }) => updated === null, cell: ({ updated }) => updated },
                    { label: text('table.added_by'), cell: ({ addedBy }) => addedBy },
                ]}
                onDelete={({ id }) => save(`email-visibility/${id}`, { method: 'DELETE' })}
                empty={t('no_results', { search: search.trim() })}
            />
            {!hasOwn && <p className="text-sm text-muted-foreground">{text('empty_hint')}</p>}
            {isAdding && <AddAddresses path="email-visibility" only={ONLY} words="privacy.visibility" onClose={() => setIsAdding(false)} />}
        </Part>
    );
}
