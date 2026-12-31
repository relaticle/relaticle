import { usePage } from '@inertiajs/react';
import { Lock, Search, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { InputGroup, InputGroupAddon, InputGroupInput } from '@/components/ui/input-group';
import { ask } from '../../lib/ask';
import { useFrame } from '../../lib/frame';
import { useStrings } from '../../lib/strings';
import { fieldErrors } from '../../lib/toast';
import { send } from '../../lib/send';
import { Dialog } from '../Dialog';
import { ToneBadge } from '../ToneBadge';
import { Moment, orNever, type MomentText } from './Moment';
import { PermissionList, type Permission } from './PermissionList';
import { RowButton } from './RowButton';
import { SettingsTable } from './SettingsTable';

type Token = {
    id: number;
    name: string;
    workspace: string | null;
    permissions: string[];
    granted: string[];
    grantable: Permission[];
    expires: string | null;
    lastUsed: MomentText | null;
    created: MomentText | null;
};

export function TokenTable() {
    const t = useStrings();
    const { url } = useFrame();
    const { tokens } = usePage<{ tokens: Token[] }>().props;
    const [search, setSearch] = useState('');
    const [edited, setEdited] = useState<Token | null>(null);
    const query = search.trim().toLowerCase();
    const never = t('table.placeholders.never');
    const column = (name: string) => t(`table.columns.${name}`);
    const home = ({ workspace }: Token) => workspace ?? t('table.placeholders.no_workspace');

    const remove = ({ id }: Token) =>
        ask({ title: t('modals.delete.title'), body: t('modals.delete.description'), submit: t('actions.delete'), tone: 'danger', run: () => send('delete', `${url}/account/tokens/${id}`) });

    return (
        <>
            <SettingsTable
                heading={t('sections.manage.title')}
                description={t('sections.manage.description')}
                toolbar={
                    tokens.length > 0 && (
                        <InputGroup className="h-9 bg-background max-sm:h-12 sm:w-68">
                            <InputGroupAddon>
                                <Search />
                            </InputGroupAddon>
                            <InputGroupInput type="search" autoComplete="off" placeholder={t('search')} aria-label={t('search')} value={search} className="max-sm:text-base" onChange={(event) => setSearch(event.target.value)} />
                        </InputGroup>
                    )
                }
                columns={[
                    { label: column('name'), draw: ({ name }) => <span className="line-clamp-2 max-w-40 min-w-20 break-words whitespace-normal">{name}</span> },
                    { label: column('workspace'), draw: (token) => <span className="line-clamp-2 max-w-40 break-words whitespace-normal">{home(token)}</span> },
                    {
                        label: column('abilities'),
                        draw: ({ permissions }) => (
                            <span className="flex min-w-29 flex-wrap gap-1">
                                {permissions.map((permission) => (
                                    <ToneBadge key={permission} tone="primary">
                                        {permission}
                                    </ToneBadge>
                                ))}
                            </span>
                        ),
                    },
                    { label: column('expires_at'), draw: ({ expires }) => orNever(expires, never) },
                    { label: column('last_used_at'), draw: ({ lastUsed }) => orNever(lastUsed && <Moment {...lastUsed} />, never) },
                    { label: column('created_at'), draw: ({ created }) => created && <Moment {...created} /> },
                ]}
                rows={tokens.filter(({ name }) => name.toLowerCase().includes(query))}
                empty={tokens.length > 0 ? { heading: t('no_results') } : { heading: t('empty_state.heading'), text: t('empty_state.description') }}
                lines={(token) => [`${home(token)} · ${`${column('expires_at')} ${token.expires ?? never}`.replaceAll(' ', '\u00a0')}`, `${column('last_used_at')} ${token.lastUsed?.text ?? never}`]}
                actions={(token) => (
                    <>
                        <RowButton label={t('modals.permissions.tooltip')} row={token.name} onClick={() => setEdited(token)}>
                            <Lock className="text-primary-600 dark:text-primary-400" />
                        </RowButton>
                        <RowButton label={t('actions.delete')} row={token.name} onClick={() => remove(token)}>
                            <Trash2 className="text-danger-600 dark:text-danger-400" />
                        </RowButton>
                    </>
                )}
            />
            {edited && <EditPermissions token={edited} onClose={() => setEdited(null)} />}
        </>
    );
}

function EditPermissions({ token: { id, name, granted, grantable }, onClose }: { token: Token; onClose: () => void }) {
    const t = useStrings();
    const { url } = useFrame();
    const [chosen, setChosen] = useState(() => granted.filter((permission) => grantable.some(({ value }) => value === permission)));
    const [error, setError] = useState<string>();
    const [isBusy, setIsBusy] = useState(false);

    const save = async () => {
        setIsBusy(true);

        try {
            await send('put', `${url}/account/tokens/${id}`, { permissions: chosen });
            onClose();
        } catch (failure) {
            setError(fieldErrors(failure, ['permissions']).permissions);
        }

        setIsBusy(false);
    };

    return (
        <Dialog heading={t('modals.permissions.heading', { name })} submit={t('ui.submit')} width="lg" busy={isBusy} onSubmit={() => void save()} onClose={onClose}>
            <PermissionList permissions={grantable} chosen={chosen} error={error} onChange={setChosen} />
        </Dialog>
    );
}
