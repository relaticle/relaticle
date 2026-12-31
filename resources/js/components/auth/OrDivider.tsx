import { cn } from 'cn';

export const OrDivider = ({ text, className }: { text: string; className?: string }) => (
    <div className={cn('flex items-center text-gray-500 dark:text-gray-400', className)}>
        <span className="h-px flex-1 bg-gray-300 dark:bg-gray-700" />
        <span className="mx-2">{text}</span>
        <span className="h-px flex-1 bg-gray-300 dark:bg-gray-700" />
    </div>
);
