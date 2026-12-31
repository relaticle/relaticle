import { cn } from 'cn';
import { TriangleExclamationPoint } from 'lucide-react';
import type { ComponentProps, ReactNode } from 'react';
import { attributeIcon, recordChipIcon, useChat } from '../../lib/chat';
import { PathIcon } from '../PathIcon';

export function IconButton({ label, className, ...button }: ComponentProps<'button'> & { label: string }) {
    return <button type="button" aria-label={label} title={label} className={cn('chat-icon-button', className)} {...button} />;
}

export function Notice({ tone = 'warning', icon = true, className, children, ...notice }: ComponentProps<'div'> & { tone?: 'warning' | 'error'; icon?: boolean }) {
    return (
        <div className={cn('chat-notice', `chat-notice-${tone}`, className)} {...notice}>
            {icon && <TriangleExclamationPoint aria-hidden="true" />}
            {children}
        </div>
    );
}

export function RecordGlyph({ type, className }: { type: string; className?: string }) {
    const path = recordChipIcon(type);

    return path ? <PathIcon d={path} className={className} /> : null;
}

export function AttributeGlyph({ type, className }: { type?: string | null; className?: string }) {
    const path = attributeIcon(type);

    return path ? <PathIcon d={path} className={className} data-attribute-icon="" /> : null;
}

// Icons and replies the scripts hand over as markup they have already cleaned.
export function Markup({ html, ...span }: ComponentProps<'span'> & { html: string }) {
    return <span {...span} dangerouslySetInnerHTML={{ __html: html }} />;
}

export function RecordChip({ type, label, href, className, children, ...chip }: { type: string; label: string; href?: string | null; className?: string; children?: ReactNode } & Omit<ComponentProps<'a'>, 'type' | 'href'>) {
    const inside = (
        <>
            {children ?? <RecordGlyph type={type} />}
            <span className="chat-chip-label">{label}</span>
        </>
    );

    return href ? (
        <a href={href} data-record-type={type} className={cn('chat-chip', className)} {...chip}>
            {inside}
        </a>
    ) : (
        <span data-record-type={type} className={cn('chat-chip', className)} {...(chip as ComponentProps<'span'>)}>
            {inside}
        </span>
    );
}

export function WebLinks({ urls }: { urls: string[] }) {
    return (
        <span className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5">
            {urls.map((url, index) => (
                <a
                    key={index}
                    href={url.startsWith('http') ? url : `https://${url}`}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="min-w-0 truncate text-primary-600 hover:underline dark:text-primary-400"
                >
                    {url}
                </a>
            ))}
        </span>
    );
}

export function Working({ className }: { className?: string }) {
    const chat = useChat();

    return (
        <div data-chat-loading-indicator="" className={cn('flex items-center gap-2 text-xs', className)}>
            <span aria-hidden="true" className="size-1.5 rounded-full bg-gray-400 motion-safe:animate-pulse dark:bg-gray-500" />
            <span data-chat-loading-label="">{chat.pendingLabel}</span>
        </div>
    );
}
