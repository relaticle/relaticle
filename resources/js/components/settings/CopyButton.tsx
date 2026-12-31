import { Check, Copy } from 'lucide-react';
import { useEffect, useState } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { toClipboard } from '../../lib/copy';

const SAID_FOR = 2000;

type Props = { value: string; label: string; text: string; copied: string };

export function CopyButton({ value, label, text, copied }: Props) {
    const [isCopied, setIsCopied] = useState(false);
    const Icon = isCopied ? Check : Copy;

    useEffect(() => {
        if (isCopied) {
            const timer = setTimeout(() => setIsCopied(false), SAID_FOR);

            return () => clearTimeout(timer);
        }
    }, [isCopied]);

    return (
        <Button
            variant="ghost"
            size="xs"
            aria-label={isCopied ? copied : label}
            className={cn('max-sm:h-11 max-sm:text-sm', isCopied ? 'text-success-600 dark:text-success-400' : 'text-muted-foreground')}
            onClick={async () => setIsCopied(await toClipboard(value))}
        >
            <Icon />
            {isCopied ? copied : text}
        </Button>
    );
}
