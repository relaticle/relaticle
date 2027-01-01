import { Check, CircleCheck, CircleX, Copy, PanelRight } from 'lucide-react';
import { useState, type MouseEvent, type ReactNode } from 'react';
import { cn } from 'cn';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import { toClipboard } from '../../lib/copy';
import { request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { tellFailure } from '../../lib/toast';
import { Panel } from '../Panel';
import { RecordChip } from './RecordChip';
import type { Cell, Column, LinkValue, Palettes, RecordValue } from './types';

const COPIED_FOR = 2000;

type Props = { cell: Cell; column: Pick<Column, 'kind' | 'label'>; icon: string; shape: string | null; palettes: Palettes; linksUrl?: string; onPreview?: () => void };

export const holdsLinks = (column: Pick<Column, 'kind'>) => ['links', 'records', 'linked'].includes(column.kind);

export const isBlank = (column: Pick<Column, 'kind'>, cell: Cell) => column.kind !== 'checkbox' && !cell.pending && !cell.text && !cell.color && !cell.badges?.length;

// A rated value leaves room for its dot.
const valueLook = 'min-h-10 px-3 py-2 tablet:min-h-11 tablet:py-2.5 text-sm/6 text-gray-950 data-confidence:pr-7 dark:text-white';

export function CellValue({ cell, column, icon, shape, linksUrl, palettes, onPreview }: Props) {
    const t = useStrings();
    const { marks } = cell;

    if (cell.pending) {
        return (
            <div {...marks} className={cn(valueLook, 'animate-pulse truncate text-muted-foreground')}>
                {cell.pending}
            </div>
        );
    }

    switch (column.kind) {
        case 'title':
        case 'member':
            return (
                <div className={cn(valueLook, 'flex w-full items-center gap-2', column.kind === 'title' && !shape && 'font-medium')}>
                    <div className="flex min-w-0 flex-1 items-center">
                        {cell.text && <RecordChip name={cell.text} image={cell.image} icon={column.kind === 'title' && shape ? icon : null} shape={(column.kind === 'title' && shape) || undefined} />}
                    </div>
                    {column.kind === 'title' && onPreview && (
                        <Button
                            variant="outline"
                            size="icon-xs"
                            data-preview-trigger=""
                            title={t('ui.preview')}
                            aria-label={t('ui.preview')}
                            className="opacity-0 transition-opacity duration-75 group-focus-within/row:opacity-100 group-hover/row:opacity-100 group-has-aria-expanded/row:opacity-100 focus-visible:opacity-100 pointer-coarse:opacity-100 [&_svg]:size-3.5! [&_svg]:text-gray-500! dark:[&_svg]:text-gray-400!"
                            onClick={(event) => {
                                event.preventDefault();
                                event.stopPropagation();
                                onPreview();
                            }}
                        >
                            <PanelRight />
                        </Button>
                    )}
                </div>
            );
        case 'checkbox':
            return (
                <div {...marks} className={valueLook}>
                    {cell.checked ? <CircleCheck className="size-6 text-primary-600 dark:text-primary-400" /> : <CircleX className="size-6 text-gray-400 dark:text-gray-500" />}
                    <span className="sr-only">{t(cell.checked ? 'ui.yes' : 'ui.no')}</span>
                </div>
            );
        case 'badges':
            return (
                <div {...marks} className={cn(valueLook, 'flex items-center gap-1 *:not-first:shrink')}>
                    {cell.badges?.map((badge) => <ValueBadge key={badge.label} label={badge.label} palette={badge.color ? palettes[badge.color] : undefined} />)}
                    {cell.more && (
                        <span className="shrink-0!">
                            <ValueBadge label={`+${cell.more}`} />
                        </span>
                    )}
                </div>
            );
        case 'color':
            return (
                <div {...marks} className={valueLook}>
                    {cell.color && (
                        <div className="size-6 rounded-md ring-1 ring-gray-950/10 dark:ring-white/20" style={{ backgroundColor: cell.color }}>
                            <span className="sr-only">{cell.color}</span>
                        </div>
                    )}
                </div>
            );
        case 'links':
            return <LinksCell links={cell.links ?? []} marks={marks} label={column.label} />;
        case 'records':
            return <RecordsCell cell={cell} url={linksUrl} />;
        case 'linked':
            return <LinkedCell records={cell.records ?? []} label={column.label} />;
        default:
            return (
                <div {...marks} className={cn(valueLook, 'truncate')} title={cell.title}>
                    {cell.text}
                </div>
            );
    }
}

export function ValueBadge({ label, palette }: { label: string; palette?: Record<string, string> }) {
    return (
        <Badge
            style={palette}
            className={cn(
                'max-w-full min-w-5 justify-start rounded-lg border-0 px-1.5 tracking-tight ring-1 ring-inset',
                palette
                    ? 'bg-(--color-50) text-(--text) ring-(--color-600)/10 dark:bg-(--color-400)/10 dark:text-(--dark-text) dark:ring-(--color-400)/30'
                    : 'bg-gray-50 text-gray-600 ring-gray-600/10 dark:bg-gray-400/10 dark:text-gray-200 dark:ring-gray-400/20',
            )}
        >
            <span className="truncate">{label}</span>
        </Badge>
    );
}

type MoreProps = { hidden: number; label: string; className: string; marks?: Record<string, string>; first: ReactNode; onOpen?: () => void; children: ReactNode };

function MoreValues({ hidden, label, className, marks, first, onOpen, children }: MoreProps) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);

    if (hidden === 0) {
        return (
            <div {...marks} className={cn(valueLook, 'flex items-center')}>
                {first}
            </div>
        );
    }

    const change = (opens: boolean, { event }: { event: Event }) => {
        if (event.target instanceof Element && event.target.closest('a')) {
            return;
        }

        setIsOpen(opens);

        if (opens) {
            onOpen?.();
        }
    };

    return (
        <Popover open={isOpen} onOpenChange={change}>
            <PopoverTrigger nativeButton={false} aria-haspopup="menu" render={<div {...marks} />} className={cn(valueLook, 'flex cursor-pointer items-center gap-2 outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset')}>
                {first}
                <span className="shrink-0 text-gray-500 dark:text-gray-400" aria-hidden="true">
                    +{hidden}
                </span>
                <span className="sr-only">{t('ui.more_hidden', { count: hidden })}</span>
            </PopoverTrigger>
            <Panel title={label} role="menu" sideOffset={4} className={className} onClose={() => setIsOpen(false)}>
                {children}
            </Panel>
        </Popover>
    );
}

const menuRow = 'flex min-h-menu-row items-center rounded-menu-item px-2 hover:bg-muted max-sm:min-h-12';

function LinksCell({ links, marks, label }: { links: LinkValue[]; marks?: Record<string, string>; label: string }) {
    return (
        <MoreValues hidden={Math.max(0, links.length - 1)} label={label} className="w-64" marks={marks} first={links[0] && <CopyableLink link={links[0]} />}>
            {links.map((link) => (
                <div key={link.href} role="menuitem" className={menuRow}>
                    <CopyableLink link={link} />
                </div>
            ))}
        </MoreValues>
    );
}

export function CopyableLink({ link, isInCell = true }: { link: LinkValue; isInCell?: boolean }) {
    const t = useStrings();
    const [copied, setCopied] = useState(false);

    const copy = async (event: MouseEvent) => {
        event.preventDefault();
        event.stopPropagation();
        setCopied(await toClipboard(link.copy));
        setTimeout(() => setCopied(false), COPIED_FOR);
    };

    return (
        <span className="group/value relative inline-flex min-w-0 items-center rounded py-0.5 transition-colors hover:bg-gray-100 dark:hover:bg-gray-700">
            <a
                href={link.href}
                target={link.external ? '_blank' : undefined}
                rel={link.external ? 'noopener noreferrer' : undefined}
                title={link.title}
                className={`block max-w-full truncate text-primary-600 underline decoration-gray-300 decoration-1 underline-offset-2 dark:text-primary-400 dark:decoration-gray-600 ${isInCell ? 'text-sm' : ''}`}
                onClick={isInCell ? (event) => event.stopPropagation() : undefined}
            >
                {link.label}
            </a>
            <button
                type="button"
                aria-label={t('ui.copy', { value: link.label })}
                className="absolute top-1/2 right-0 -translate-y-1/2 rounded-r bg-gradient-to-r from-gray-100/90 via-gray-100/100 to-gray-100 py-0.5 pr-1 pl-2 opacity-0 transition-opacity duration-300 group-hover/value:opacity-100 focus:opacity-100 focus:ring-2 focus:ring-primary-500 focus:ring-offset-1 focus:outline-none dark:from-gray-700/0 dark:via-gray-700/70 dark:to-gray-700"
                onClick={copy}
            >
                {copied ? <Check className="size-3.5 text-green-500" /> : <Copy className="size-3.5 text-primary-500" />}
            </button>
            <span aria-live="polite" className="sr-only">
                {copied && t('ui.copied', { value: link.copy })}
            </span>
        </span>
    );
}

function RecordLink({ record, className }: { record: RecordValue; className: string }) {
    const chip = <RecordChip name={record.name} image={record.avatarUrl} icon={record.icon} shape={record.avatarShape} />;

    return record.url ? (
        <a href={record.url} title={record.provenance ?? undefined} className={className}>
            {chip}
        </a>
    ) : (
        <span title={record.provenance ?? undefined}>{chip}</span>
    );
}

function RecordsCell({ cell, url }: { cell: Cell; url?: string }) {
    const t = useStrings();
    const [loaded, setLoaded] = useState<RecordValue[]>();
    const shown = cell.records ?? [];
    const first = shown[0];
    const all = cell.more ? (loaded ?? shown) : shown;

    // Read on every opening, as the links may have changed since the last one.
    const load = async () => {
        if (cell.more && url) {
            try {
                setLoaded(await request<RecordValue[]>(url));
            } catch {
                tellFailure();
            }
        }
    };

    return (
        <MoreValues
            hidden={cell.more ?? Math.max(0, shown.length - 1)}
            label={t('ui.all_records')}
            className="w-56"
            first={first && <RecordLink record={first} className="max-w-full min-w-0 text-primary-600 hover:underline dark:text-primary-400" />}
            onOpen={() => void load()}
        >
            {all.map((record) => (
                <div key={record.id} role="menuitem" className={menuRow}>
                    <RecordLink record={record} className="inline-flex w-full min-w-0 text-sm text-gray-950 dark:text-white" />
                </div>
            ))}
        </MoreValues>
    );
}

const linkedLook = '-mx-1 -my-0.5 inline-flex min-w-0 max-w-full items-center rounded-md px-1 py-0.5 hover:bg-gray-950/5 dark:hover:bg-white/10 [&_.truncate]:underline [&_.truncate]:decoration-gray-300 [&_.truncate]:underline-offset-2 dark:[&_.truncate]:decoration-gray-600';

// Records of any type that belong to the row: the first, and a button that lists them all.
function LinkedCell({ records, label }: { records: RecordValue[]; label: string }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const [first] = records;

    return (
        <div className={cn(valueLook, 'flex items-center gap-1.5')}>
            {first && <RecordLink record={first} className={linkedLook} />}
            {records.length > 1 && (
                <Popover open={isOpen} onOpenChange={setIsOpen}>
                    <PopoverTrigger
                        aria-haspopup="menu"
                        aria-label={t('ui.show_all_records', { count: records.length })}
                        className="touch-target relative shrink-0 rounded-md bg-gray-950/5 px-1.5 py-0.5 text-xs font-medium text-gray-600 tabular-nums outline-none hover:bg-gray-950/10 hover:text-gray-950 focus-visible:ring-2 focus-visible:ring-ring aria-expanded:bg-gray-950/10 aria-expanded:text-gray-950 dark:bg-white/10 dark:text-gray-300 dark:hover:bg-white/20 dark:hover:text-white dark:aria-expanded:bg-white/20 dark:aria-expanded:text-white"
                    >
                        +{records.length - 1}
                    </PopoverTrigger>
                    <Panel title={label} role="menu" sideOffset={6} className="w-64" onClose={() => setIsOpen(false)}>
                        {records.map((record) => (
                            <div key={record.id} role="menuitem" className={menuRow}>
                                <RecordLink record={record} className="inline-flex w-full min-w-0 text-sm text-gray-950 dark:text-white" />
                            </div>
                        ))}
                    </Panel>
                </Popover>
            )}
        </div>
    );
}
