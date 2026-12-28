import { RotateCw, WifiOff } from 'lucide-react';
import { useId, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { useStrings } from '../../lib/strings';

// Stands where the records would be.
export function Message({ icon, heading, text, children }: { icon: ReactNode; heading: string; text?: string; children?: ReactNode }) {
    const id = useId();

    return (
        <section aria-labelledby={id} className="flex flex-col items-center gap-1 px-6 py-12 text-center">
            <span className="mb-3 flex size-10 items-center justify-center rounded-full bg-muted text-muted-foreground">{icon}</span>
            <h3 id={id} className="text-base font-semibold">
                {heading}
            </h3>
            {text && <p className="text-sm text-muted-foreground">{text}</p>}
            {children && <div className="mt-4">{children}</div>}
        </section>
    );
}

export function LoadFailed({ onRetry }: { onRetry: () => void }) {
    const t = useStrings();

    return (
        <Message icon={<WifiOff className="size-5" />} heading={t('load_failed.heading')} text={t('load_failed.description')}>
            <Button variant="outline" tabIndex={0} className="max-sm:h-11" onClick={onRetry}>
                <RotateCw />
                {t('load_failed.retry')}
            </Button>
        </Message>
    );
}
