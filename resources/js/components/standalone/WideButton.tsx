import { cn } from 'cn';
import { LoaderCircle } from 'lucide-react';
import type { ComponentProps } from 'react';
import { Button, buttonVariants } from '@/components/ui/button';

type Look = NonNullable<Parameters<typeof buttonVariants>[0]>['variant'];

// As wide as the form and high enough for a thumb on a phone.
export const wideLook = 'h-9 w-full max-sm:h-12 max-sm:rounded-xl max-sm:text-base';
export const paperLook = 'border-gray-950/10 bg-white shadow-xs hover:bg-gray-50 dark:border-white/20 dark:bg-white/5 dark:hover:bg-white/10';

type Props = Omit<ComponentProps<typeof Button>, 'variant'> & { variant?: Look; busy?: boolean };

export const WideButton = ({ busy = false, variant = 'default', className, children, ...button }: Props) => (
    <Button variant={variant} disabled={busy} focusableWhenDisabled={busy} {...button} className={cn(wideLook, variant === 'outline' && paperLook, className)}>
        {busy && <LoaderCircle className="size-4 animate-spin" />}
        {children}
    </Button>
);
