import { cn } from 'cn';
import type { ReactNode } from 'react';
import { PostForm } from './PostForm';

// Reads as a link and leaves the page with a POST, such as signing out.
export const PostButton = ({ url, className, children }: { url: string; className?: string; children: ReactNode }) => (
    <PostForm url={url} className="contents">
        <button type="submit" className={cn('touch-target relative font-medium text-gray-700 underline underline-offset-2 hover:text-gray-950 max-sm:-my-2.5 max-sm:min-h-11 dark:text-gray-200 dark:hover:text-white', className)}>
            {children}
        </button>
    </PostForm>
);
