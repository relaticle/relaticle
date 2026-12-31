import { Trash2, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog';
import type { EmailState, OpenEmail } from '../../lib/composer';
import { useStrings } from '../../lib/strings';
import EmailForm from './EmailForm';
import { EmailStrings } from './EmailStrings';
import { ToolButton } from './EmailTools';

// The reply under the message it answers. It has no window of its own, only a bar whose button throws it away.
export default function InlineReply({ state, email }: { state: EmailState; email: OpenEmail }) {
    return (
        <EmailStrings client={email.client}>
            <Reply state={state} email={email} />
        </EmailStrings>
    );
}

function Reply({ state, email }: { state: EmailState; email: OpenEmail }) {
    const t = useStrings();
    const reply = useRef<HTMLDivElement>(null);
    const [isAsking, setIsAsking] = useState(false);

    const discard = () => {
        if (reply.current?.querySelector('.tiptap')?.textContent.trim()) {
            setIsAsking(true);
        } else {
            state.discard();
        }
    };

    return (
        <div ref={reply} data-inline-composer="" className="shrink-0">
            <div className="sticky top-0 z-10 flex h-10 items-center justify-between gap-2 border-t-2 border-dashed border-gray-200 bg-white px-4 sm:px-6 dark:border-gray-700 dark:bg-gray-900">
                <span className="text-sm font-medium text-primary-600 dark:text-primary-400">{t('composer.draft')}</span>
                <ToolButton label={t('composer.actions.discard')} className="p-1.5 hover:bg-danger-50 hover:text-danger-600 dark:hover:bg-danger-400/10 dark:hover:text-danger-400" onClick={discard}>
                    <X className="max-sm:hidden" />
                    <Trash2 className="sm:hidden" />
                </ToolButton>
            </div>
            <EmailForm state={state} email={email} isInline onDiscard={discard} />
            <AlertDialog open={isAsking} onOpenChange={setIsAsking}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{t('form.discard_title')}</AlertDialogTitle>
                        <AlertDialogDescription>{t('form.discard_body')}</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel className="max-sm:h-11 max-sm:text-base">{t('form.discard_keep')}</AlertDialogCancel>
                        <AlertDialogAction variant="destructive" className="max-sm:h-11 max-sm:text-base" onClick={state.discard}>
                            {t('form.discard')}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}
