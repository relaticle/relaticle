import { Head, usePage } from '@inertiajs/react';
import { cn } from 'cn';
import { ChevronDown, CircleArrowUp, Clock, Headset, LoaderCircle } from 'lucide-react';
import { useState } from 'react';
import { ButtonLink } from '@/components/ButtonLink';
import { openUpgrade, Upgrade } from '@/components/frame/Upgrade';
import { WorkspaceImage } from '@/components/frame/MenuLinks';
import { SheetBar } from '@/components/SheetBar';
import { Logo } from '@/components/standalone/Logo';
import { PostButton } from '@/components/standalone/PostButton';
import { paperLook, WideButton, wideLook } from '@/components/standalone/WideButton';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useLeave } from '@/lib/leave';
import { OwnStrings, useStrings, type Strings } from '@/lib/strings';
import type { UpgradeOffer } from '@/lib/upgrade';
import { usePayment } from '../../components/usePayment';

type Props = {
    session: { url: string; strings: Strings };
    isActivating: boolean;
    heading: string;
    body: string;
    restart: { label: string; url: string } | null;
    offer: UpgradeOffer | null;
    workspaces: { name: string; image: string; url: string }[];
    help: { canExtendTrial: boolean; contactUrl: string } | null;
    urls: { privacy: string; signOut: string };
};

const paperLink = cn(wideLook, paperLook);
const footerLink = 'font-normal text-gray-500 no-underline transition hover:text-gray-950 max-sm:my-0 max-sm:inline-flex max-sm:min-h-11 max-sm:items-center dark:text-gray-400 dark:hover:text-white';

export default function PausedBilling() {
    const t = useStrings();
    const { session, isActivating, offer, urls } = usePage<Props>().props;

    return (
        <div className="flex flex-1 flex-col px-6">
            <Head title={t('title')} />
            <header className="flex justify-center pt-10 sm:pt-14">
                <Logo className="h-8 text-gray-950 dark:text-white" />
            </header>
            <main className="flex flex-1 items-center justify-center py-10 sm:py-16">
                <div className="w-full max-w-sm text-center">{isActivating ? <Activating /> : <Paused />}</div>
            </main>
            <footer className="flex flex-wrap items-center justify-center gap-x-6 gap-y-2 pb-8 text-sm text-gray-500 max-sm:pb-[max(1rem,env(safe-area-inset-bottom))] dark:text-gray-400">
                <span>{t('copyright')}</span>
                <a href={urls.privacy} className={footerLink}>
                    {t('privacy')}
                </a>
                <PostButton url={urls.signOut} className={footerLink}>
                    {t('sign_out')}
                </PostButton>
            </footer>
            {offer && (
                <OwnStrings value={session.strings}>
                    <Upgrade offer={offer} />
                </OwnStrings>
            )}
        </div>
    );
}

// The server leads to the workspace as soon as it is open.
function Activating() {
    const t = useStrings();
    const isLate = usePayment('isActivating', (isActivating) => !isActivating);

    return (
        <div role="status">
            {isLate ? (
                <>
                    <h1 className="font-display text-xl font-semibold tracking-tight text-gray-950 dark:text-white">{t('delayed_title')}</h1>
                    <p className="mt-2 text-[15px]/6 text-pretty text-gray-600 dark:text-gray-400">{t('delayed_body')}</p>
                </>
            ) : (
                <div className="flex flex-col items-center gap-4">
                    <LoaderCircle className="size-6 animate-spin text-primary" />
                    <h1 className="text-sm font-medium text-gray-700 dark:text-gray-200">{t('activating')}</h1>
                </div>
            )}
        </div>
    );
}

function Paused() {
    const t = useStrings();
    const { session, heading, body, restart, offer, workspaces, help } = usePage<Props>().props;
    const { isLeaving, leave } = useLeave();

    return (
        <>
            <h1 className="font-display text-2xl font-semibold tracking-tight text-balance text-gray-950 dark:text-white">{heading}</h1>
            <p className="mt-2 text-[15px]/6 text-pretty text-gray-600 dark:text-gray-400">{body}</p>
            {(restart || offer) && (
                <div className="mt-8 flex flex-col gap-3">
                    {restart && (
                        <ButtonLink href={restart.url} className={cn(wideLook, 'h-10')}>
                            <Headset className="size-5" />
                            {restart.label}
                        </ButtonLink>
                    )}
                    {offer && (
                        <WideButton variant={restart ? 'outline' : 'default'} className="h-10" onClick={openUpgrade}>
                            <CircleArrowUp className="size-5" />
                            {t('continue')}
                        </WideButton>
                    )}
                </div>
            )}
            {workspaces.length > 0 && <Switcher workspaces={workspaces} />}
            {help && (
                <div className="mt-14 flex flex-col items-center gap-3">
                    <p className="text-sm text-gray-500 dark:text-gray-400">{t('help')}</p>
                    {help.canExtendTrial && (
                        <WideButton variant="outline" busy={isLeaving} onClick={() => void leave(`${session.url}/billing/trial-extension`)}>
                            {!isLeaving && <Clock className="size-5" />}
                            {t('extend')}
                        </WideButton>
                    )}
                    <ButtonLink variant="outline" href={help.contactUrl} className={paperLink}>
                        <Headset className="size-5" />
                        {t('contact')}
                    </ButtonLink>
                </div>
            )}
        </>
    );
}

function Switcher({ workspaces }: Pick<Props, 'workspaces'>) {
    const t = useStrings();
    const { strings } = usePage<Props>().props.session;
    const [isOpen, setIsOpen] = useState(false);

    return (
        <DropdownMenu open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger className="mt-5 inline-flex items-center gap-1 rounded-sm text-sm font-medium text-gray-600 transition outline-none hover:text-gray-950 focus-visible:ring-2 focus-visible:ring-ring aria-expanded:text-gray-950 max-sm:min-h-11 dark:text-gray-400 dark:hover:text-white dark:aria-expanded:text-white">
                {t('switch')}
                <ChevronDown className="size-4" />
            </DropdownMenuTrigger>
            <OwnStrings value={strings}>
                <DropdownMenuContent align="center" sideOffset={8} aria-label={t('switch')} heading={<SheetBar title={t('switch')} onClose={() => setIsOpen(false)} />}>
                    {workspaces.map((workspace) => (
                        <DropdownMenuItem key={workspace.url} render={<a href={workspace.url} />}>
                            <WorkspaceImage workspace={workspace} />
                            <span className="truncate">{workspace.name}</span>
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuContent>
            </OwnStrings>
        </DropdownMenu>
    );
}
