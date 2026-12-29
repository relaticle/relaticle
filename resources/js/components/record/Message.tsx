import { RotateCw, WifiOff } from 'lucide-react';
import { useId, type AriaRole, type ReactNode } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { useStrings } from '../../lib/strings';

type Props = { icon: ReactNode; heading: string; text?: string; className?: string; role?: AriaRole; children?: ReactNode };

// Stands where the records would be.
export function Message({ icon, heading, text, className, role, children }: Props) {
    const id = useId();

    return (
        <section role={role} aria-labelledby={id} className={cn('flex flex-col items-center gap-1 px-6 py-12 text-center', className)}>
            <span className="mb-3 flex size-10 items-center justify-center rounded-full bg-background text-primary-600 shadow-xs ring-1 ring-border dark:bg-white/5 dark:text-primary-400">{icon}</span>
            <h3 id={id} className="text-base font-semibold">
                {heading}
            </h3>
            {text && <p className="max-w-xs text-sm text-balance text-muted-foreground">{text}</p>}
            {children && <div className="mt-4">{children}</div>}
        </section>
    );
}

export function LoadFailed({ onRetry, className }: { onRetry: () => void; className?: string }) {
    const t = useStrings();

    return (
        <Message role="alert" className={className} icon={<WifiOff className="size-5" />} heading={t('load_failed.heading')} text={t('load_failed.description')}>
            <Button variant="outline" tabIndex={0} className="max-sm:h-11" onClick={onRetry}>
                <RotateCw />
                {t('load_failed.retry')}
            </Button>
        </Message>
    );
}
