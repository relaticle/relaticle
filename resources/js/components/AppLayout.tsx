import type { ReactNode } from 'react';
import { Toaster } from '@/components/ui/toast';
import { useStrings } from '../lib/strings';

const TOAST_TIME = 6000;

// Stays while one page gives way to the next, so a message survives the change.
export function AppLayout({ children }: { children: ReactNode }) {
    const t = useStrings();

    return (
        <Toaster closeLabel={t('ui.close')} timeout={TOAST_TIME}>
            {children}
        </Toaster>
    );
}
