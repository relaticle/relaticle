import { usePage } from '@inertiajs/react';
import { Passkeys } from '../../components/settings/Passkeys';
import { Sessions } from '../../components/settings/Sessions';
import { accountLayout, AccountPage } from '../../components/settings/SettingsPage';
import { SignInAccounts } from '../../components/settings/SignInAccounts';
import { TwoFactor } from '../../components/settings/TwoFactor';
import { UpdatePassword } from '../../components/settings/UpdatePassword';
import { useStrings } from '../../lib/strings';

export default function Security() {
    const t = useStrings();
    const { providers } = usePage<{ providers: unknown[] }>().props;

    return (
        <AccountPage title={t('title')}>
            <UpdatePassword />
            <Passkeys />
            {providers.length > 0 && <SignInAccounts />}
            <TwoFactor />
            <Sessions />
        </AccountPage>
    );
}

Security.layout = accountLayout;
