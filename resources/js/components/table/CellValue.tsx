import { Check, CircleCheck, CircleX, Copy, PanelRight } from 'lucide-react';
import { useState, type KeyboardEvent, type MouseEvent, type ReactNode } from 'react';
import { useStrings } from '../../lib/strings';
import { Popover } from '../Popover';
import { RecordChip } from './RecordChip';
import type { Cell, Column, LinkValue, Palettes, RecordValue } from './types';

const COPIED_FOR = 2000;

type Props = { cell: Cell; column: Pick<Column, 'kind' | 'label'>; icon: string; palettes: Palettes; linksUrl?: string; onPreview?: () => void };

export const holdsLinks = (column: Pick<Column, 'kind'>) => column.kind === 'links' || column.kind === 'records';

export function CellValue({ cell, column, icon, linksUrl, palettes, onPreview }: Props) {
    const t = useStrings();
    const marks = cell.pending ? { ...cell.marks, 'data-value-pending': cell.pending } : cell.marks;

    switch (column.kind) {
        case 'title':
        case 'member':
            return (
                <div className="flex w-full items-center gap-2 px-3 py-2 text-sm text-gray-950 dark:text-white">
                    <div className="flex min-w-0 flex-1 flex-wrap items-center gap-x-2 gap-y-1">
                        {cell.text ? (
                            <RecordChip name={cell.text} image={cell.image} icon={column.kind === 'title' ? icon : null} shape={column.kind === 'title' ? 'rounded' : undefined} />
                        ) : (
                            <span className="fi-linked-records-cell-empty" />
                        )}
                    </div>
                    {column.kind === 'title' && onPreview && (
                        <button
                            type="button"
                            title={t('ui.preview')}
                            aria-label={t('ui.preview')}
                            className="fi-icon-btn fi-size-xs fi-record-preview-trigger"
                            onClick={(event) => {
                                event.preventDefault();
                                event.stopPropagation();
                                onPreview();
                            }}
                        >
                            <PanelRight className="fi-icon fi-size-sm" />
                        </button>
                    )}
                </div>
            );
        case 'checkbox':
            return (
                <div {...marks} className="fi-ta-icon">
                    {cell.checked ? <CircleCheck className="fi-icon fi-size-lg fi-color fi-color-primary fi-text-color-600 dark:fi-text-color-400" /> : <CircleX className="fi-icon fi-size-lg" />}
                    <span className="fi-sr-only">{t(cell.checked ? 'ui.yes' : 'ui.no')}</span>
                </div>
            );
        case 'badges':
            return cell.badges ? (
                <div {...marks} className="fi-ta-text-item fi-ta-text fi-ta-text-has-badges">
                    <span className="flex flex-wrap gap-1">
                        {cell.badges.map((badge) => (
                            <Badge key={badge.label} label={badge.label} palette={badge.color ? palettes[badge.color] : undefined} />
                        ))}
                        {cell.more && <span className="text-sm text-gray-400 dark:text-gray-500">+{cell.more}</span>}
                    </span>
                </div>
            ) : (
                <div {...marks} className="fi-ta-text" />
            );
        case 'color':
            return <div {...marks} className="fi-ta-color">{cell.color && <div className="fi-ta-color-item" style={{ backgroundColor: cell.color }} />}</div>;
        case 'links':
            return <LinksCell links={cell.links ?? []} marks={marks} label={column.label} />;
        case 'records':
            return <RecordsCell cell={cell} url={linksUrl} />;
        default:
            return cell.text ? (
                <div {...marks} className="fi-ta-text fi-ta-text-item fi-size-sm" title={cell.title}>
                    {cell.text}
                </div>
            ) : (
                <div {...marks} className="fi-ta-text" />
            );
    }
}

export function Badge({ label, palette, classes = '' }: { label: string; palette?: Record<string, string>; classes?: string }) {
    return (
        <span className={`fi-badge fi-size-sm ${palette ? 'fi-color' : ''} ${classes}`} style={palette}>
            {label}
        </span>
    );
}

type MoreProps = { hidden: number; label: string; width: string; marks?: Record<string, string>; first: ReactNode; onOpen?: () => void; children: ReactNode };

function MoreValues({ hidden, label, width, marks, first, onOpen, children }: MoreProps) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);

    const toggle = () => {
        if (!isOpen) {
            onOpen?.();
        }

        setIsOpen(!isOpen);
    };

    if (hidden === 0) {
        return (
            <div {...marks} className="fi-ta-text relative">
                {first}
            </div>
        );
    }

    const press = (event: KeyboardEvent) => {
        if (event.target === event.currentTarget && ['Enter', ' '].includes(event.key)) {
            event.preventDefault();
            toggle();
        }
    };

    return (
        <div {...marks} className="fi-ta-text relative cursor-pointer" tabIndex={0} role="button" data-pop-trigger aria-haspopup="menu" aria-expanded={isOpen} onClick={toggle} onKeyDown={press}>
            <span className="inline-flex max-w-full items-center gap-x-2 text-left">
                {first}
                <span className="shrink-0 text-sm whitespace-nowrap text-gray-400 dark:text-gray-500" aria-hidden="true">
                    +{hidden}
                </span>
                <span className="sr-only">{t('ui.more_hidden', { count: hidden })}</span>
            </span>
            {isOpen && (
                <Popover title={label} label={label} role="menu" gap={4} className={`z-50 rounded-menu popover-surface p-1 ${width}`} onClose={() => setIsOpen(false)}>
                    <div className="max-h-menu-max overflow-y-auto" onClick={(event) => event.stopPropagation()}>
                        {children}
                    </div>
                </Popover>
            )}
        </div>
    );
}

const menuRow = 'flex min-h-menu-row items-center rounded-menu-item px-2 transition-colors hover:bg-gray-50 dark:hover:bg-gray-800';

function LinksCell({ links, marks, label }: { links: LinkValue[]; marks?: Record<string, string>; label: string }) {
    return (
        <MoreValues hidden={Math.max(0, links.length - 1)} label={label} width="w-64" marks={marks} first={links[0] && <CopyableLink link={links[0]} />}>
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

    const copy = (event: MouseEvent) => {
        event.preventDefault();
        event.stopPropagation();
        void navigator.clipboard.writeText(link.copy);
        setCopied(true);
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
        <a href={record.url} title={record.provenance ?? undefined} className={className} onClick={(event) => event.stopPropagation()}>
            {chip}
        </a>
    ) : (
        <span title={record.provenance ?? undefined}>{chip}</span>
    );
}

function RecordsCell({ cell, url }: { cell: Cell; url?: string }) {
    const t = useStrings();
    const [all, setAll] = useState<RecordValue[]>(() => (cell.more ? [] : (cell.records ?? [])));
    const first = cell.records?.[0];

    const load = async () => {
        if (url && all.length === 0) {
            const response = await fetch(url, { headers: { Accept: 'application/json' } });

            setAll(response.ok ? ((await response.json()) as RecordValue[]) : []);
        }
    };

    return (
        <MoreValues
            hidden={cell.more ?? Math.max(0, (cell.records?.length ?? 0) - 1)}
            label={t('ui.all_records')}
            width="w-56"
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
