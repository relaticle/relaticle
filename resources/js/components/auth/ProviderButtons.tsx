import { cn } from 'cn';
import { useState } from 'react';
import { track } from '../../lib/analytics';
import { lastLogin, rememberLogin } from '../../lib/last-login';
import { useStrings } from '../../lib/strings';
import { ButtonLink } from '../ButtonLink';
import { ProviderLogo } from '../standalone/ProviderLogo';
import { paperLook, wideLook } from '../standalone/WideButton';

export type Provider = { name: string; label: string; url: string };

export function ProviderButtons({ providers }: { providers: Provider[] }) {
    const t = useStrings();
    const [last] = useState(lastLogin);

    return (
        <div className="flex flex-col gap-3">
            {providers.map(({ name, label, url }) => (
                <ButtonLink
                    key={name}
                    variant="outline"
                    href={url}
                    className={cn(wideLook, paperLook)}
                    onClick={() => {
                        rememberLogin(name);
                        track(`${name}_auth_started`);
                    }}
                >
                    <ProviderLogo name={name} className="mr-0.5 size-5" />
                    {label}
                    {last === name && <span className="ms-0.5 rounded-full bg-primary-100 px-2 py-0.5 text-xs font-medium text-primary-700 dark:bg-primary-500/20 dark:text-primary-300">{t('login.last_used')}</span>}
                </ButtonLink>
            ))}
        </div>
    );
}
