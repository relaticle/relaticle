import { router } from '@inertiajs/react';
import { useState } from 'react';
import { AlertDialog, AlertDialogContent, AlertDialogDescription, AlertDialogTitle } from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import type { Invitation } from '../../lib/frame';
import { request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';
import { InvitationDetails } from '../InvitationDetails';

// Someone asks the member to join their workspace. Only an answer closes it, and then the next one comes.
export function PendingInvitation({ invitation: { id, url: answers, image, heading, text, email, members, role, accept } }: { invitation: Invitation }) {
    const t = useStrings();
    const [isBusy, setIsBusy] = useState(false);

    const answer = async (method: 'PUT' | 'DELETE') => {
        setIsBusy(true);

        try {
            const { url, notice } = await request<{ url?: string; notice?: Toast }>(answers, { method });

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
                <InvitationDetails email={email} members={members} role={role} />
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
