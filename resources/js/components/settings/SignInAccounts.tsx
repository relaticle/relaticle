import { usePage } from '@inertiajs/react';
import { useFrame } from '../../lib/frame';
import { useStrings } from '../../lib/strings';
import { send } from '../../lib/send';
import { BrandIcon } from './BrandIcon';
import { Entries, Entry, EntryAction } from './Entries';
import { IdentityDialog, useChange } from './IdentityDialog';
import { Section, SectionButton } from './Section';

type Account = { id: string; label: string; address: string | null; icon: string; provider: string; added: string; canLeave: boolean };
type Provider = { name: string; label: string; icon: string; url: string };

const words = 'sections.sign_in_accounts';

export function SignInAccounts() {
    const t = useStrings();
    const { url } = useFrame();
    const { accounts, providers } = usePage<{ accounts: Account[]; providers: Provider[] }>().props;
    const [change, setChange] = useChange('link_account', 'unlink_provider');
    const provider = providers.find(({ name }) => change?.change === 'link_account' && name === change.target);
    const account = accounts.find(({ id }) => change?.change === 'unlink_provider' && id === change.target);
    const close = () => setChange(null);

    // The page is on its way out, so the dialog stays busy.
    const leaveFor = (address: string) => {
        window.location.assign(address);

        return new Promise(() => {});
    };

    return (
        <Section heading={t(`${words}.title`)} description={t(`${words}.description`)}>
            <div className="flex flex-col gap-4">
                <Entries empty={t(`${words}.empty`)}>
                    {accounts.map(({ id, label, address, icon, provider: name, added, canLeave }) => (
                        <Entry
                            key={id}
                            before={<BrandIcon d={icon} className="size-5 text-gray-500 dark:text-gray-400" />}
                            title={address ?? name}
                            notes={[t(`${words}.added`, { time: added }), address === null && t(`${words}.address_unknown`), !canLeave && t(`${words}.only_method`)]}
                        >
                            {canLeave && <EntryAction label={t(`${words}.disconnect`)} name={t(`${words}.disconnect_account`, { account: label })} isDanger onClick={() => setChange({ change: 'unlink_provider', target: id })} />}
                        </Entry>
                    ))}
                </Entries>
                <div className="flex flex-wrap gap-3">
                    {providers.map(({ name, label, icon }) => (
                        <SectionButton key={name} isSmall variant="outline" onClick={() => setChange({ change: 'link_account', target: name })}>
                            <BrandIcon d={icon} />
                            {t(`${words}.connect`, { provider: label })}
                        </SectionButton>
                    ))}
                </div>
            </div>
            {change && provider && (
                <IdentityDialog
                    {...change}
                    heading={t(`${words}.connect`, { provider: provider.label })}
                    description={t(`${words}.connect_description`, { provider: provider.label })}
                    submit={t(`${words}.continue`)}
                    run={() => leaveFor(provider.url)}
                    onClose={close}
                />
            )}
            {change && account && (
                <IdentityDialog
                    {...change}
                    heading={t(`${words}.disconnect_heading`)}
                    description={t(`${words}.disconnect_description`, { account: account.label })}
                    submit={t(`${words}.disconnect`)}
                    tone="danger"
                    run={() => send('delete', `${url}/account/sign-in-accounts/${account.id}`)}
                    onClose={close}
                />
            )}
        </Section>
    );
}
