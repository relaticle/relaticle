import { useMemo, type ReactNode } from 'react';
import type { ComposerClient } from '../../lib/composer';
import { useFrame } from '../../lib/frame';
import { OwnStrings } from '../../lib/strings';

// An email is written with the words of the frame, wherever it stands, and with those of its own text tools.
export function EmailStrings({ client: { form }, children }: { client: Pick<ComposerClient, 'form'>; children: ReactNode }) {
    const { strings } = useFrame();
    const own = useMemo(() => ({ ...strings, form }), [strings, form]);

    return <OwnStrings value={own}>{children}</OwnStrings>;
}
