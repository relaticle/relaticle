import { ArrowRight, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Sheet, SheetClose, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { useFrame } from '../../lib/frame';
import { useRelated } from '../../lib/related';
import { useStrings } from '../../lib/strings';
import { fieldsLook, footerButton, footerLook } from '../form/FormSheet';
import { PathIcon } from '../PathIcon';
import { Skeleton } from '../record/layout';
import { LoadFailed } from '../record/Message';

type Change = { label: string; old: string; new: string; full: { old: string; new: string } | null };

export type Opened = { id: number; icon: string; name: string; about: string };

type Props = { opened: Opened | null; isOpen: boolean; onClose: () => void };

// Every value that one save changed. The rows of the table only have room for the first.
export function ActivityChanges({ opened, isOpen, onClose }: Props) {
    const t = useStrings();

    return (
        <Sheet open={isOpen} onOpenChange={(open) => !open && onClose()}>
            <SheetContent showCloseButton={false} className="gap-0 data-[side=right]:w-full data-[side=right]:max-sm:border-l-0 data-[side=right]:sm:max-w-4xl">
                {opened && (
                    <>
                        <SheetHeader className="flex-row items-start gap-5 border-b px-4 py-3">
                            <span className="grid size-10 shrink-0 place-items-center self-center rounded-full bg-primary-100 text-primary-600 dark:bg-primary-500/20 dark:text-primary-400 max-sm:-ml-2">
                                <PathIcon d={opened.icon} className="size-6" />
                            </span>
                            <div className="min-w-0 flex-1">
                                <SheetTitle className="text-sm/5 font-semibold wrap-anywhere max-sm:text-base/6">{opened.name}</SheetTitle>
                                <SheetDescription>{opened.about}</SheetDescription>
                            </div>
                            <SheetClose render={<Button variant="ghost" size="icon" tabIndex={-1} aria-label={t('ui.close')} className="-my-1 text-muted-foreground max-sm:-mr-2 max-sm:size-11" />}>
                                <X className="size-5" />
                            </SheetClose>
                        </SheetHeader>
                        <div className={fieldsLook}>
                            <Changes key={opened.id} id={opened.id} />
                        </div>
                        <SheetFooter className={footerLook}>
                            <SheetClose render={<Button variant="outline" className={`${footerButton} max-sm:w-full`} />}>{t('activity.changes_modal.close')}</SheetClose>
                        </SheetFooter>
                    </>
                )}
            </SheetContent>
        </Sheet>
    );
}

function Changes({ id }: { id: number }) {
    const t = useStrings();
    const { url } = useFrame();
    const { answer: changes, status, read } = useRelated<Change[]>(`${url}/workspace/activity/${id}`);

    if (!changes) {
        return status === 'failed' ? <LoadFailed onRetry={read} /> : <Skeleton rows={3} />;
    }

    return (
        <dl className="divide-y divide-gray-100 rounded-lg border border-gray-200 dark:divide-white/5 dark:border-white/10">
            {changes.map(({ label, full, ...change }, index) => (
                <div key={index} className="grid gap-1 px-4 py-3 sm:grid-cols-[minmax(0,9rem)_minmax(0,1fr)] sm:gap-4">
                    <dt className="text-xs font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400">{label}</dt>
                    {full ? (
                        <dd className="grid gap-2">
                            <Side label={t('activity.full_change.before')}>{full.old}</Side>
                            <Side label={t('activity.full_change.after')}>{full.new}</Side>
                        </dd>
                    ) : (
                        <dd className="flex flex-wrap items-baseline gap-x-2 gap-y-1 text-sm wrap-anywhere">
                            <span className="text-gray-500 line-through decoration-gray-300 dark:text-gray-400 dark:decoration-gray-600">{change.old}</span>
                            <ArrowRight aria-hidden="true" className="size-3 shrink-0 self-center text-gray-300 dark:text-gray-600" />
                            <span className="font-medium text-gray-950 dark:text-white">{change.new}</span>
                        </dd>
                    )}
                </div>
            ))}
        </dl>
    );
}

const Side = ({ label, children }: { label: string; children: string }) => (
    <div>
        <p className="text-[11px] font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400">{label}</p>
        <p className="mt-1 max-h-64 overflow-y-auto rounded-md border border-gray-200 bg-white px-3 py-2 text-sm break-words whitespace-pre-line text-gray-700 dark:border-white/10 dark:bg-white/2 dark:text-gray-300">{children}</p>
    </div>
);
