import type { ReactNode } from 'react';
import { Toaster } from '@/components/ui/toast';
import { useFrame } from '../lib/frame';
import { OwnStrings, useStrings } from '../lib/strings';
import { Boundary } from './Boundary';
import { Frame } from './frame/Frame';
import { ValueMenu } from './values/ValueMenu';

const TOAST_TIME = 6000;

// Stays while one page gives way to the next, so a message survives the change.
export function AppLayout({ isAccount = false, children }: { isAccount?: boolean; children: ReactNode }) {
    const t = useStrings();
    const { strings } = useFrame();

    return (
        <Toaster closeLabel={t('ui.close')} timeout={TOAST_TIME}>
            <OwnStrings value={strings}>
                <Boundary retryWith={children}>
                    <Frame isAccount={isAccount}>{children}</Frame>
                </Boundary>
            </OwnStrings>
            <ValueMenu />
        </Toaster>
    );
}
