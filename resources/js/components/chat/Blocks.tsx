import { ArrowRight, ArrowUpRight } from 'lucide-react';
import { useChat, type Block, type Column, type Field, type Message, type RecordCardBlock, type RecordsTableBlock, type Row } from '../../lib/chat';
import { useStrings } from '../../lib/strings';
import { AttributeGlyph, RecordChip, RecordGlyph, WebLinks } from './parts';
import { PathIcon } from '../PathIcon';

export function DisplayBlock({ message, block }: { message: Message; block: Block }) {
    return <div className="w-full">{block.block === 'records_table' ? <RecordsTable message={message} block={block} /> : <RecordCard block={block} />}</div>;
}

function BlockIcon({ type }: { type: string }) {
    return (
        <span className="chat-block-icon empty:hidden" aria-hidden="true">
            <RecordGlyph type={type} />
        </span>
    );
}

function RecordsTable({ message, block }: { message: Message; block: RecordsTableBlock }) {
    const chat = useChat();
    const t = useStrings();
    const columns = block.columns ?? [];
    const title = chat.blockTitle(block);
    const sort = chat.blockSortLabel(block);
    const openUrl = chat.blockOpenUrl(block);
    const canExpand = chat.blockCanExpand(block);
    const rowsId = chat.blockKey(message, block);

    return (
        <div data-block={block.block} className="chat-block">
            <div className="chat-block-header justify-between">
                <span className="flex min-w-0 items-center gap-2">
                    <BlockIcon type={block.type} />
                    <span className="chat-block-title">{title}</span>
                    {sort && (
                        <span data-block-sort="" className="truncate text-sm text-gray-500 dark:text-gray-400">
                            {`· ${sort}`}
                        </span>
                    )}
                </span>
                {chat.blockHasMore(message, block) && <span className="chat-block-meta tabular-nums">{chat.blockFooter(message, block)}</span>}
            </div>

            <div id={rowsId} aria-live="off" tabIndex={0} role="region" aria-label={title} className="overflow-x-auto">
                <table aria-label={title} className="w-full text-sm">
                    {columns.length > 1 && (
                        <thead className="border-b border-(--border-subtle) bg-(--surface-table-head-bg)">
                            <tr>
                                {columns.map((column) => (
                                    <th key={column.key} scope="col" className="px-4 py-2 text-start text-xs font-medium whitespace-nowrap text-gray-500 dark:text-gray-400">
                                        {chat.blockColumnLabel(block, column)}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                    )}
                    <tbody className="divide-y divide-(--border-subtle)">
                        {chat.blockVisibleRows(message, block).map((row) => (
                            <tr key={row.id} className="transition-colors hover:bg-(--surface-row-hover-bg)">
                                {columns.map((column) => (
                                    <td key={column.key} className="max-w-48 px-4 py-2 align-middle text-sm text-gray-700 tabular-nums dark:text-gray-300">
                                        <BlockCell block={block} row={row} column={column} />
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
                {(block.rows ?? []).length === 0 && <p className="px-4 py-3 text-xs text-gray-500 dark:text-gray-400">{t('blocks.no_records')}</p>}
            </div>

            {(canExpand || openUrl) && (
                <div className="chat-block-footer justify-between">
                    {canExpand && (
                        <button
                            type="button"
                            data-block-toggle=""
                            aria-expanded={chat.blockIsExpanded(message, block)}
                            aria-controls={rowsId}
                            className="chat-link text-xs text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200"
                            onClick={() => chat.toggleBlockExpanded(message, block)}
                        >
                            {chat.blockToggleLabel(message, block)}
                        </button>
                    )}
                    {openUrl && (
                        <a data-block-open-link="" href={openUrl} className="chat-link inline-flex items-center gap-1 text-xs text-primary-600 dark:text-primary-400">
                            <span>{chat.blockOpenUrlLabel(block)}</span>
                            <ArrowUpRight className="size-3 shrink-0" aria-hidden="true" />
                        </a>
                    )}
                </div>
            )}
        </div>
    );
}

function BlockCell({ block, row, column }: { block: RecordsTableBlock; row: Row; column: Column }) {
    const chat = useChat();
    const cell = chat.blockCell(row, column);

    if (Array.isArray(cell)) {
        return (
            <span className="flex flex-wrap gap-1">
                {cell.map((record) => (
                    <RecordChip key={record.url ?? record.label} type={record.type} label={record.label} href={record.url} />
                ))}
            </span>
        );
    }

    if (chat.blockCellLinksRecord(block, row, column)) {
        return <RecordChip type={chat.blockRowType(block, row)} label={String(cell ?? '')} href={row.url} />;
    }

    const more = chat.blockCellMore(row, column);

    return (
        <span className="flex min-w-0 gap-1">
            <span title={cell ? String(cell) : undefined} className={cell ? 'min-w-0 truncate' : 'min-w-0 truncate text-gray-400/75 dark:text-gray-500'}>
                {cell || '—'}
            </span>
            {more && (
                <span data-block-cell-more="" className="shrink-0 text-gray-500 dark:text-gray-400">
                    {more}
                </span>
            )}
        </span>
    );
}

function RecordCard({ block }: { block: RecordCardBlock }) {
    const t = useStrings();
    const fields = block.fields ?? [];

    return (
        <div data-block={block.block} className="chat-block">
            <div className="group/header chat-block-header">
                <BlockIcon type={block.type} />
                {block.url ? (
                    <a data-record-title="" data-record-type={block.type} href={block.url} className="chat-block-title flex flex-1 items-center justify-between gap-2">
                        <span className="truncate">{block.title}</span>
                        <ArrowUpRight
                            className="size-3.5 shrink-0 text-gray-400 transition-colors group-hover/header:text-gray-700 dark:text-gray-500 dark:group-hover/header:text-gray-200"
                            aria-hidden="true"
                        />
                    </a>
                ) : (
                    <span data-record-title="" data-record-type={block.type} className="chat-block-title">
                        {block.title}
                    </span>
                )}
            </div>
            {fields.length > 0 ? (
                <div className="divide-y divide-(--border-subtle)">
                    {fields.map((field, index) => (
                        <div key={index} data-record-field-row="" className="px-4 py-0">
                            <FieldRow field={field} />
                        </div>
                    ))}
                </div>
            ) : (
                <p className="px-4 py-3 text-xs text-gray-500 dark:text-gray-400">{t('blocks.no_fields')}</p>
            )}
        </div>
    );
}

function FieldRow({ field }: { field: Field }) {
    const value = field.new ?? field.value ?? '';
    const values = field.values?.length ? field.values : null;

    return (
        <div className="chat-field">
            <span className="chat-field-label">
                <AttributeGlyph type={field.attribute_icon} className="chat-field-icon" />
                <span>{field.label}</span>
            </span>
            <span className="chat-field-value">
                <span className="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5">
                    {field.old && <span className={field.type === 'badges' ? 'chat-chip chat-chip-old' : 'chat-value-old'}>{field.old}</span>}
                    <span className="flex max-w-full min-w-0 items-center gap-x-1.5">
                        {field.old && (value !== '' || values) && <ArrowRight className="chat-value-arrow" aria-hidden="true" />}
                        <span className="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5">
                            {field.icon && <PathIcon d={field.icon} className="size-4 shrink-0 text-gray-400 dark:text-gray-500" />}
                            <FieldValue type={field.type} value={value} values={values} />
                        </span>
                    </span>
                </span>
            </span>
        </div>
    );
}

function FieldValue({ type, value, values }: { type?: string; value: string; values: string[] | null }) {
    if (type === 'badges') {
        return (
            <span className="flex flex-wrap gap-1">
                {values?.map((badge, index) => (
                    <span key={index} className="chat-chip">
                        {badge}
                    </span>
                ))}
            </span>
        );
    }

    if (type === 'boolean') {
        return <span className="chat-chip">{value}</span>;
    }

    if (type === 'link') {
        return <WebLinks urls={values ?? [value].filter(Boolean)} />;
    }

    return <span className={value.includes('\n') ? 'min-w-0 break-words whitespace-pre-wrap' : 'min-w-0 break-words'}>{values?.join(', ') ?? value}</span>;
}
