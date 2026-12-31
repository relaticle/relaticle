import { Check, ExternalLink, Minus, Table } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog as DialogRoot, DialogClose, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useStrings } from '../lib/strings';
import { ButtonLink } from './ButtonLink';
import { CornerClose } from './Dialog';

export type Comparison = { roles: string[]; rows: { label: string; granted: boolean[] }[]; helpUrl: string };

// The link beside a choice of roles, and the window with what each role may do.
export function CompareRoles({ compare }: { compare: Comparison }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);

    return (
        <>
            <Button variant="link" className="h-5 px-0 max-sm:-my-3 max-sm:h-11" onClick={() => setIsOpen(true)}>
                <Table />
                {t('actions.compare_roles')}
            </Button>
            {isOpen && <Comparing compare={compare} onClose={() => setIsOpen(false)} />}
        </>
    );
}

function Comparing({ compare: { roles, rows, helpUrl }, onClose }: { compare: Comparison; onClose: () => void }) {
    const t = useStrings();
    const cell = 'px-0.5 py-2 text-center sm:px-3';
    const first = 'px-1 py-2 text-left sm:px-3';

    return (
        <DialogRoot open onOpenChange={(open) => !open && onClose()}>
            <DialogContent showCloseButton={false} className="max-h-[calc(100dvh-2rem)] grid-rows-[auto_minmax(0,1fr)_auto] sm:max-w-2xl">
                <DialogHeader className="pr-8">
                    <DialogTitle>{t('actions.compare_roles')}</DialogTitle>
                    <CornerClose />
                </DialogHeader>
                <div tabIndex={0} role="region" aria-label={t('actions.compare_roles')} className="overflow-auto outline-none focus-visible:ring-2 focus-visible:ring-ring">
                    <table className="w-full text-xs sm:text-sm">
                        <thead>
                            <tr className="border-b">
                                <th scope="col" className={first}>
                                    <span className="sr-only">{t('role_matrix.capability_column')}</span>
                                </th>
                                {roles.map((role) => (
                                    <th key={role} scope="col" className={`${cell} font-medium text-gray-700 dark:text-gray-200`}>
                                        {role}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map(({ label, granted }) => (
                                <tr key={label} className="border-b border-gray-100 dark:border-white/5">
                                    <th scope="row" className={`${first} font-normal text-gray-700 dark:text-gray-200`}>
                                        {label}
                                    </th>
                                    {granted.map((isGranted, index) => (
                                        <td key={roles[index]} className={cell}>
                                            {isGranted ? <Check className="mx-auto size-4 text-success-600 dark:text-success-400" /> : <Minus className="mx-auto size-4 text-gray-300 dark:text-gray-600" />}
                                            <span className="sr-only">{t(isGranted ? 'role_matrix.granted' : 'role_matrix.not_granted')}</span>
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <DialogFooter className="sm:justify-between">
                    <ButtonLink variant="link" href={helpUrl} target="_blank" rel="noopener" className="px-0 max-sm:h-11 max-sm:text-base">
                        {t('actions.compare_roles_help_link')}
                        <ExternalLink />
                        <span className="sr-only">{t('role_matrix.opens_in_new_tab')}</span>
                    </ButtonLink>
                    <DialogClose render={<Button variant="outline" className="max-sm:h-11 max-sm:text-base" />}>{t('ui.close')}</DialogClose>
                </DialogFooter>
            </DialogContent>
        </DialogRoot>
    );
}
