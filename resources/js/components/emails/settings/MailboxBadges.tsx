import { RefreshCw, TriangleAlert, Zap } from 'lucide-react';
import { useStrings } from '../../../lib/strings';
import { ToneBadge } from '../../ToneBadge';
import { Explained } from './Explained';
import type { Mailbox } from './types';

const signLook = 'touch-target relative cursor-pointer rounded-md outline-none focus-visible:ring-2 focus-visible:ring-ring max-sm:after:absolute max-sm:after:-inset-3';

export function DefaultBadge({ className }: { className?: string }) {
    const t = useStrings();

    return (
        <ToneBadge tone="info" className={className}>
            {t('mailboxes.default_badge')}
        </ToneBadge>
    );
}

// How far the import is.
export function SyncBadge({ progress: { percent, text, shows } }: { progress: NonNullable<Mailbox['progress']> }) {
    const t = useStrings();
    const label = t('mailboxes.importing');

    return (
        <span role="progressbar" aria-busy="true" aria-label={label} aria-valuemin={0} aria-valuemax={100} aria-valuenow={percent ?? undefined} aria-valuetext={text}>
            <ToneBadge tone="info">
                <RefreshCw className="motion-safe:animate-spin" />
                {label} {shows && text}
            </ToneBadge>
        </span>
    );
}

// Whether the mailbox works, and what stands in the way when it does not.
export function StatusBadge({ mailbox: { status } }: { mailbox: Mailbox }) {
    const Icon = status.isFine ? Zap : TriangleAlert;
    const badge = (
        <ToneBadge tone={status.tone}>
            <Icon />
            {status.label}
        </ToneBadge>
    );

    return status.hint ? (
        <Explained title={status.label} text={status.hint} trigger={<button type="button" className={signLook} />}>
            {badge}
        </Explained>
    ) : (
        badge
    );
}

export const CannotSend = ({ email, text }: { email: string; text: string }) => (
    <Explained title={email} text={text} trigger={<button type="button" className={signLook} />}>
        <ToneBadge tone="warning">
            <TriangleAlert />
        </ToneBadge>
    </Explained>
);
