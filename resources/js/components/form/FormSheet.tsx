import { X } from 'lucide-react';
import { useState, type ReactNode, type RefObject } from 'react';
import { cn } from 'cn';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Sheet, SheetClose, SheetContent, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { isPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';

export const footerButton = 'max-sm:h-12 max-sm:rounded-xl max-sm:text-base';
export const footerLook = 'mt-0 flex-row justify-end border-t py-4 max-sm:pt-3 max-sm:pb-[max(0.75rem,env(safe-area-inset-bottom))] sm:px-6';
export const fieldsLook = 'flex min-h-0 flex-1 scroll-py-6 flex-col gap-5 overflow-y-auto overscroll-contain px-4 py-5 sm:px-6';

type Props = { isOpen: boolean; heading?: string; isEdited: RefObject<boolean>; className?: string; onClose: () => void; children?: ReactNode };

// Without children the form is still on its way. A phone fills the whole screen, so there it asks before typed words are lost.
export function FormSheet({ isOpen, heading, isEdited, className, onClose, children }: Props) {
    const t = useStrings();
    const [isLeaving, setIsLeaving] = useState(false);

    const close = () => {
        setIsLeaving(false);
        onClose();
    };
    const leave = () => (isPhone() && isEdited.current ? setIsLeaving(true) : close());

    return (
        <Sheet open={isOpen} onOpenChange={(open) => !open && leave()}>
            <SheetContent
                showCloseButton={false}
                aria-busy={!children}
                className={cn('gap-0 data-[side=right]:max-sm:border-l-0 max-sm:top-(--visible-top,0px)! max-sm:bottom-(--keyboard-height,0px)! max-sm:h-auto! data-[side=right]:w-full data-[side=right]:sm:max-w-4xl', className)}
            >
                <SheetHeader className="h-12 flex-row items-center justify-between border-b py-0 pr-2 sm:px-6 sm:pr-4">
                    <SheetTitle className="truncate text-sm font-semibold max-sm:text-base">{heading}</SheetTitle>
                    <SheetClose render={<Button variant="ghost" size="icon" tabIndex={-1} aria-label={t('ui.close')} className="text-muted-foreground max-sm:size-11" />}>
                        <X className="size-5" />
                    </SheetClose>
                </SheetHeader>
                {children ?? (
                    <div aria-hidden="true" className="flex flex-col gap-6 px-4 py-5 sm:px-6">
                        {[0, 1, 2, 3].map((row) => (
                            <div key={row} className="flex animate-pulse flex-col gap-2">
                                <div className="h-4 w-24 rounded bg-muted" />
                                <div className="h-9 rounded-lg bg-muted max-sm:h-12" />
                            </div>
                        ))}
                    </div>
                )}
                <AlertDialog open={isLeaving} onOpenChange={setIsLeaving}>
                    <AlertDialogContent>
                        <AlertDialogHeader>
                            <AlertDialogTitle>{t('form.discard_title')}</AlertDialogTitle>
                            <AlertDialogDescription>{t('form.discard_body')}</AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                            <AlertDialogCancel className={footerButton}>{t('form.discard_keep')}</AlertDialogCancel>
                            <AlertDialogAction variant="destructive" className={footerButton} onClick={close}>
                                {t('form.discard')}
                            </AlertDialogAction>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                </AlertDialog>
            </SheetContent>
        </Sheet>
    );
}
