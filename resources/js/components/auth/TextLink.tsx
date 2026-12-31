import { cn } from 'cn';
import type { ComponentProps } from 'react';
import { Link } from '@inertiajs/react';

// To another page of the same document. A thumb gets 44px on a phone, and the line stays as high as the text.
export const TextLink = ({ className, ...link }: ComponentProps<typeof Link>) => (
    <Link {...link} className={cn('touch-target relative inline-flex items-center gap-1.5 text-sm font-medium text-primary-600 underline-offset-2 hover:underline max-sm:-my-2.5 max-sm:min-h-11 dark:text-primary-300', className)} />
);
