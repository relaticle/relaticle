import { cn } from 'cn';
import type { ComponentProps } from 'react';
import { buttonVariants } from '@/components/ui/button';

type Props = ComponentProps<'a'> & Pick<NonNullable<Parameters<typeof buttonVariants>[0]>, 'variant' | 'size'>;

// Base UI's Button calls everything it draws a button, also a link.
export const ButtonLink = ({ variant, size, className, ...link }: Props) => <a tabIndex={0} {...link} className={cn(buttonVariants({ variant, size, className }))} />;
