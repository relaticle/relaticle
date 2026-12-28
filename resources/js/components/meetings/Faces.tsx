import { User } from 'lucide-react';
import { cn } from 'cn';
import type { MeetingRow } from './types';

export function Face({ src, alt = '', className }: { src: string; alt?: string; className?: string }) {
    const look = 'size-8 shrink-0 rounded-full';

    return src ? (
        <img src={src} alt={alt} className={cn(look, 'object-cover', className)} />
    ) : (
        <span aria-hidden="true" className={cn(look, 'flex items-center justify-center bg-gray-100 text-gray-600 ring-1 ring-gray-950/5 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10', className)}>
            <User className="size-1/2" />
        </span>
    );
}

export function Faces({ attendees: { shown, more, moreNames } }: Pick<MeetingRow, 'attendees'>) {
    if (shown.length === 0) {
        return <span className="text-muted-foreground">&mdash;</span>;
    }

    return (
        <span className="flex items-center gap-1.5">
            <span className="flex -space-x-1.5">
                {shown.map((person) => (
                    <span key={person.tooltip} title={person.tooltip}>
                        <Face src={person.src} className="size-6 ring-2 ring-background dark:ring-background" />
                        <span className="sr-only">{person.alt}</span>
                    </span>
                ))}
            </span>
            {more > 0 && (
                <span title={moreNames ?? undefined} className="text-xs text-muted-foreground">
                    +{more}
                </span>
            )}
        </span>
    );
}
