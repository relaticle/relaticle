import { Download, Paperclip } from 'lucide-react';
import type { ReactNode } from 'react';
import { useStrings } from '../../lib/strings';
import { ButtonLink } from '../ButtonLink';
import type { EmailFile } from './types';

const TINTS: [string[], string][] = [
    [['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'svg'], 'bg-amber-50 text-amber-700 dark:bg-amber-400/10 dark:text-amber-400'],
    [['pdf'], 'bg-red-50 text-red-700 dark:bg-red-400/10 dark:text-red-400'],
    [['doc', 'docx', 'rtf', 'txt', 'md'], 'bg-primary-50 text-primary-700 dark:bg-primary-400/10 dark:text-primary-400'],
    [['xls', 'xlsx', 'csv', 'numbers'], 'bg-emerald-50 text-emerald-700 dark:bg-emerald-400/10 dark:text-emerald-400'],
];

export function Files({ files }: { files: EmailFile[] }) {
    const t = useStrings();

    if (files.length === 0) {
        return null;
    }

    return (
        <div className="flex max-h-28 shrink-0 flex-wrap items-center gap-2 overflow-y-auto border-b border-gray-100 px-6 py-2.5 max-sm:px-4 dark:border-gray-800">
            <Paperclip className="size-4 shrink-0 text-muted-foreground" />
            {files.map(({ name, size, url }, index) => (
                <FileCard key={index} name={name} size={size ?? t('emails.reader.attachments.processing')} isFaded={!url}>
                    {url && <FileLink url={url} label={t('composer.download_attachment')} />}
                </FileCard>
            ))}
        </div>
    );
}

type CardProps = { name: string; size: string; isFaded?: boolean; children?: ReactNode };

export function FileCard({ name, size, isFaded = false, children }: CardProps) {
    const kind = name.includes('.') ? name.slice(name.lastIndexOf('.') + 1).toLowerCase() : '';
    const tint = TINTS.find(([kinds]) => kinds.includes(kind))?.[1] ?? 'bg-muted text-muted-foreground';

    return (
        <div className={`flex max-w-64 items-center gap-2.5 rounded-xl border px-2.5 py-1.5 ${isFaded ? 'opacity-60' : ''}`}>
            <span aria-hidden="true" className={`flex size-8 shrink-0 items-center justify-center rounded-lg text-[9px] leading-none font-bold uppercase ${tint}`}>
                {kind ? kind.slice(0, 4) : <Paperclip className="size-4" />}
            </span>
            <span className="min-w-0 flex-1">
                <span title={name} className="block truncate text-xs font-medium">
                    {name}
                </span>
                <span className="block truncate text-[11px] text-muted-foreground tabular-nums">{size}</span>
            </span>
            {children}
        </div>
    );
}

export const FileLink = ({ url, label }: { url: string; label: string }) => (
    <ButtonLink variant="ghost" size="icon-xs" className="text-muted-foreground max-sm:size-11" href={url} download aria-label={label} title={label}>
        <Download />
    </ButtonLink>
);
