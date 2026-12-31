import { usePage } from '@inertiajs/react';
import { Monitor, Smartphone } from 'lucide-react';
import { useFrame } from '../../lib/frame';
import { useStrings } from '../../lib/strings';
import { send } from '../../lib/send';
import { IdentityDialog, useChange } from './IdentityDialog';
import { Section, SectionButton } from './Section';

type Session = { platform: string | null; browser: string | null; isDesktop: boolean; address: string | null; isCurrent: boolean; lastActive: string };

const words = 'sections.browser_sessions';

export function Sessions() {
    const t = useStrings();
    const { url } = useFrame();
    const { sessions } = usePage<{ sessions: Session[] }>().props;
    const [change, setChange] = useChange('end_sessions');
    const unknown = t(`${words}.labels.unknown_device`);

    return (
        <Section heading={t(`${words}.title`)} description={t(`${words}.description`)}>
            <div className="flex flex-col gap-6">
                <p className="text-sm">{t(`${words}.notice`)}</p>
                {sessions.length > 0 && (
                    <ul className="flex flex-col gap-6 max-sm:gap-1.5">
                        {sessions.map(({ platform, browser, isDesktop, address, isCurrent, lastActive }, index) => {
                            const Icon = isDesktop ? Monitor : Smartphone;

                            return (
                                <li key={index} className="flex items-center gap-3">
                                    <Icon className="size-8 shrink-0" />
                                    <div>
                                        <p className="text-sm">
                                            {platform ?? unknown} - {browser ?? unknown}
                                        </p>
                                        <p className="text-xs text-gray-500 dark:text-gray-400">
                                            {address}, {isCurrent ? <span className="font-semibold">{t(`${words}.labels.current_device`)}</span> : `${t(`${words}.labels.last_active`)} ${lastActive}`}
                                        </p>
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                )}
                <SectionButton onClick={() => setChange({ change: 'end_sessions', target: null })}>{t('actions.log_out_other_browsers')}</SectionButton>
            </div>
            {change && (
                <IdentityDialog
                    {...change}
                    heading={t('modals.log_out_other_browsers.title')}
                    description={t('modals.log_out_other_browsers.description')}
                    submit={t('actions.log_out_other_browsers')}
                    run={() => send('delete', `${url}/account/sessions`)}
                    onClose={() => setChange(null)}
                />
            )}
        </Section>
    );
}
