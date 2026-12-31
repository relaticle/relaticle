import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useFrame } from '../../lib/frame';
import { Refused } from '../../lib/http';
import { canUsePasskeys, isCancelled, registerPasskey } from '../../lib/passkeys';
import { useStrings } from '../../lib/strings';
import { fieldErrors } from '../../lib/toast';
import { send } from '../../lib/send';
import { Dialog, TextField } from '../Dialog';
import { Entries, Entry, EntryAction } from './Entries';
import { IdentityDialog, useChange } from './IdentityDialog';
import { Section, SectionButton } from './Section';

type Passkey = { id: number; name: string; authenticator: string | null; added: string; lastUsed: string | null };

const words = 'sections.passkeys';

export function Passkeys() {
    const t = useStrings();
    const { url } = useFrame();
    const { passkeys } = usePage<{ passkeys: Passkey[] }>().props;
    const [change, setChange] = useChange('add_passkey', 'delete_passkey');
    const [renamed, setRenamed] = useState<Passkey | null>(null);
    const close = () => setChange(null);

    const register = async () => {
        await registerPasskey(t(`${words}.default_name`)).catch((failure) => {
            throw isCancelled(failure) ? failure : new Refused({ identity: t('notifications.passkey_registration_failed.title') });
        });

        router.reload({ only: ['passkeys', 'accounts', 'identity'] });
    };

    return (
        <Section heading={t(`${words}.title`)} description={t(`${words}.description`)}>
            <div className="flex flex-col gap-4">
                <Entries empty={t(`${words}.empty`)}>
                    {passkeys.map((passkey) => (
                        <Entry
                            key={passkey.id}
                            title={
                                <>
                                    {passkey.name}
                                    {passkey.authenticator && <span className="rounded bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-200">{passkey.authenticator}</span>}
                                </>
                            }
                            notes={[t(`${words}.added`, { time: passkey.added }), passkey.lastUsed && t(`${words}.last_used`, { time: passkey.lastUsed })]}
                        >
                            <EntryAction label={t(`${words}.rename`)} name={`${t(`${words}.rename`)} ${passkey.name}`} onClick={() => setRenamed(passkey)} />
                            <EntryAction label={t(`${words}.remove`)} name={`${t(`${words}.remove`)} ${passkey.name}`} isDanger onClick={() => setChange({ change: 'delete_passkey', target: String(passkey.id) })} />
                        </Entry>
                    ))}
                </Entries>
                {canUsePasskeys() ? (
                    <SectionButton isSmall onClick={() => setChange({ change: 'add_passkey', target: null })}>
                        {t(`${words}.add_passkey`)}
                    </SectionButton>
                ) : (
                    <p className="text-sm text-gray-500 dark:text-gray-400">{t(`${words}.unsupported`)}</p>
                )}
            </div>
            {renamed && <Rename passkey={renamed} onClose={() => setRenamed(null)} />}
            {change?.change === 'add_passkey' && (
                <IdentityDialog {...change} heading={t(`${words}.add_passkey`)} description={t(`${words}.add_description`)} submit={t(`${words}.register`)} run={register} onClose={close} />
            )}
            {change?.change === 'delete_passkey' && (
                <IdentityDialog
                    {...change}
                    heading={t(`${words}.remove_confirm_title`)}
                    description={t(`${words}.remove_confirm`)}
                    submit={t(`${words}.remove`)}
                    tone="danger"
                    run={() => send('delete', `${url}/account/passkeys/${change.target}`)}
                    onClose={close}
                />
            )}
        </Section>
    );
}

function Rename({ passkey, onClose }: { passkey: Passkey; onClose: () => void }) {
    const t = useStrings();
    const { url } = useFrame();
    const [name, setName] = useState(passkey.name);
    const [error, setError] = useState<string>();
    const [isBusy, setIsBusy] = useState(false);

    const save = async () => {
        setIsBusy(true);

        try {
            await send('put', `${url}/account/passkeys/${passkey.id}`, { name });
            onClose();
        } catch (failure) {
            setError(fieldErrors(failure, ['name']).name);
        }

        setIsBusy(false);
    };

    return (
        <Dialog heading={t(`${words}.rename`)} submit={t(`${words}.save`)} busy={isBusy} onSubmit={() => void save()} onClose={onClose}>
            <TextField label={t(`${words}.name_label`)} value={name} placeholder={t(`${words}.name_placeholder`)} error={error} required onChange={setName} />
        </Dialog>
    );
}
