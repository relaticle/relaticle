import { cn } from 'cn';
import type { ReactNode } from 'react';
import { csrfToken } from '../../lib/http';

// Reads as a link and leaves the page with a POST, such as signing out.
export const PostButton = ({ url, className, children }: { url: string; className?: string; children: ReactNode }) => (
    <form method="POST" action={url} className="contents">
        <input type="hidden" name="_token" value={csrfToken()} />
        <button type="submit" className={cn('touch-target relative font-medium text-gray-700 underline underline-offset-2 hover:text-gray-950 max-sm:-my-2.5 max-sm:min-h-11 dark:text-gray-200 dark:hover:text-white', className)}>
            {children}
        </button>
    </form>
);
