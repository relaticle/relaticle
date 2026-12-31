import type { ReactNode } from 'react';
import { Toaster } from '@/components/ui/toast';
import { useStrings } from '../lib/strings';
import { Frame } from './frame/Frame';
import { ValueMenu } from './values/ValueMenu';

const TOAST_TIME = 6000;

// Stays while one page gives way to the next, so a message survives the change.
export function AppLayout({ isAccount = false, children }: { isAccount?: boolean; children: ReactNode }) {
    const t = useStrings();

    return (
        <Toaster closeLabel={t('ui.close')} timeout={TOAST_TIME}>
            <Frame isAccount={isAccount}>{children}</Frame>
            <ValueMenu />
        </Toaster>
    );
}
