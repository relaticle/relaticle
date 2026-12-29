import { router } from '@inertiajs/react';
import { ShieldCheck, Users, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { AlertDialog, AlertDialogContent, AlertDialogDescription, AlertDialogTitle } from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { useFramePage } from '../../lib/frame';
import { request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';

// Someone asks the member to join their workspace. Only an answer closes it, and then the next one comes.
export function PendingInvitation() {
    const t = useStrings();
    const { frame, invitation } = useFramePage();
    const [isBusy, setIsBusy] = useState(false);

    if (!invitation) {
        return null;
    }

    const { id, image, heading, text, email, members, role, accept } = invitation;

    const answer = async (method: 'PUT' | 'DELETE') => {
        setIsBusy(true);

        try {
            const { url, notice } = await request<{ url?: string; notice?: Toast }>(`${frame.url}/pending-invitations/${id}`, { method });

            if (url) {
                window.location.assign(url);

                return;
            }

            if (notice) {
                showToast(notice);
            }

            router.reload({ only: ['invitation'], onFinish: () => setIsBusy(false) });
        } catch {
            tellFailure();
            setIsBusy(false);
        }
    };

    return (
        <AlertDialog open>
            <AlertDialogContent key={id} initialFocus={() => document.querySelector<HTMLElement>('[data-join]')} className="gap-0 overflow-y-auto p-0 data-[size=default]:sm:max-w-md">
                <div className="flex flex-col items-center gap-4 px-6 pt-8 pb-6 text-center">
                    {image && <img src={image} alt="" className="size-14 rounded-xl ring-1 ring-gray-200 dark:ring-gray-700" />}
                    <div className="space-y-1.5">
                        <AlertDialogTitle className="text-xl font-semibold tracking-tight">{heading}</AlertDialogTitle>
                        <AlertDialogDescription>{text}</AlertDialogDescription>
                    </div>
                </div>
                <div className="space-y-5 border-t px-6 py-6">
                    <p className="flex flex-col gap-0.5 rounded-xl border bg-gray-50 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between sm:gap-3 dark:bg-gray-800/40">
                        <span className="shrink-0 text-muted-foreground">{t('invitation.joining_as')}</span>
                        <span className="font-medium break-all">{email}</span>
                    </p>
                    <ul className="space-y-3">
                        <Fact icon={Users} text={members} />
                        {role && <Fact icon={ShieldCheck} text={role} />}
                    </ul>
                </div>
                <div className="flex flex-col gap-2 border-t p-6">
                    <Button size="lg" data-join="" disabled={isBusy} focusableWhenDisabled className="max-sm:h-11 max-sm:text-base" onClick={() => void answer('PUT')}>
                        {accept}
                    </Button>
                    <Button variant="ghost" size="lg" disabled={isBusy} focusableWhenDisabled className="max-sm:h-11 max-sm:text-base" onClick={() => void answer('DELETE')}>
                        {t('invitation.decline')}
                    </Button>
                </div>
            </AlertDialogContent>
        </AlertDialog>
    );
}

const Fact = ({ icon: Icon, text }: { icon: LucideIcon; text: string }) => (
    <li className="flex items-start gap-3">
        <span className="mt-px flex size-6 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
            <Icon className="size-3.5" />
        </span>
        <span className="min-w-0 text-sm text-gray-600 dark:text-gray-300">{text}</span>
    </li>
);
