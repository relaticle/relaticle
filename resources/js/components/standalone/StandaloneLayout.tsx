import { router, usePage } from '@inertiajs/react';
import { Suspense, type ReactNode } from 'react';
import { Toaster } from '@/components/ui/toast';
import { useTimezone, type Invitation, type MemberSession } from '../../lib/frame';
import { part } from '../../lib/part';
import { OwnStrings, translator, type Strings } from '../../lib/strings';
import { Boundary } from '../Boundary';

type Props = { session: Partial<MemberSession> & { url: string | null; strings: Strings }; invitation: Invitation | null };

// Few members ever see one of these, so nobody waits for them.
const Banners = part(async () => ({ default: (await import('../frame/Banners')).Banners }));
const PendingInvitation = part(async () => ({ default: (await import('../frame/PendingInvitation')).PendingInvitation }));

const TOAST_TIME = 6000;

// Around every page that fills the window on its own, for a visitor and for a member.
export function StandaloneLayout({ children }: { children: ReactNode }) {
    const { session, invitation } = usePage<Props>().props;
    const { impersonated = null, deletion = null, timezoneUrl = null, url, strings } = session;

    useTimezone(timezoneUrl);

    return (
        <Toaster closeLabel={translator(strings)('ui.close')} timeout={TOAST_TIME}>
            <div data-slot="standalone" className="flex min-h-dvh flex-col">
                <OwnStrings value={strings}>
                    <Suspense>
                        {(impersonated || deletion) && <Banners impersonated={impersonated} deletion={deletion} url={url} onKept={() => router.replaceProp('session.deletion', null)} />}
                        {invitation && <PendingInvitation invitation={invitation} />}
                    </Suspense>
                    <Boundary retryWith={children}>
                        <OwnStrings value={null}>{children}</OwnStrings>
                    </Boundary>
                </OwnStrings>
            </div>
        </Toaster>
    );
}
