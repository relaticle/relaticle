import { CircleCheck, CircleX } from 'lucide-react';
import type { ReactNode } from 'react';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';
import { Badge, CopyableLink } from '../table/CellValue';
import { RecordChip } from '../table/RecordChip';
import type { Palettes, RecordValue } from '../table/types';
import type { Detail } from './types';

type Look = { isInline?: boolean; isHighlight?: boolean };

export function Entry({ label, icon, isInline = false, isHighlight = false, children }: Look & { label: string; icon: string; children: ReactNode }) {
    return (
        <div className={`fi-in-entry ${isInline ? 'fi-in-entry-has-inline-label' : ''} ${isHighlight ? 'fi-record-highlight' : ''}`}>
            <div className="fi-in-entry-label-col">
                <div className="fi-in-entry-label-ctn">
                    <div className="fi-sc fi-inline fi-sc-has-gap fi-sc-dense">
                        <div>
                            <div className="fi-sc-component">
                                <PathIcon d={icon} className="lucide fi-color fi-color-primary fi-sc-icon fi-icon fi-size-md" />
                            </div>
                        </div>
                    </div>
                    <div className="fi-in-entry-label" role="term">
                        {label}
                    </div>
                </div>
            </div>
            <div className="fi-in-entry-content-col">
                <div className="fi-in-entry-content-ctn" role="definition">
                    <div className="fi-in-entry-content">{children}</div>
                </div>
            </div>
        </div>
    );
}

export function DetailEntry({ detail, palettes = {}, placeholder, ...look }: Look & { detail: Detail; palettes?: Palettes; placeholder?: string }) {
    const t = useStrings();

    return (
        <Entry label={detail.label} icon={detail.icon} {...look}>
            <DetailValue detail={detail} palettes={palettes} empty={detail.cell.placeholder ?? placeholder ?? t('record.empty')} />
        </Entry>
    );
}

const textItem = 'fi-in-text-item fi-size-sm fi-in-text fi-wrapped';

function DetailValue({ detail: { kind, cell }, palettes, empty }: { detail: Detail; palettes: Palettes; empty: string }) {
    const t = useStrings();
    const noValues = <span className="text-gray-400 dark:text-gray-500">{empty}</span>;

    if (kind === 'checkbox') {
        const Icon = cell.checked ? CircleCheck : CircleX;

        return (
            <div {...cell.marks} className="fi-in-icon fi-wrapped">
                <Icon className={`fi-icon fi-size-lg ${cell.checked ? 'fi-color fi-color-primary fi-text-color-500 dark:fi-text-color-500' : ''}`} />
                <span className="fi-sr-only">{t(cell.checked ? 'ui.yes' : 'ui.no')}</span>
            </div>
        );
    }

    if (kind === 'links') {
        return (
            <div {...cell.marks} className="flex flex-wrap gap-x-3 gap-y-1">
                {cell.links?.map((link) => <CopyableLink key={link.href} link={link} isInCell={false} />) ?? noValues}
            </div>
        );
    }

    if (kind === 'records') {
        return <div className="flex flex-wrap gap-x-4 gap-y-2">{cell.records?.map((record) => <LinkedRecord key={record.id} record={record} />) ?? noValues}</div>;
    }

    if (cell.badges) {
        return (
            <div {...cell.marks} className="fi-in-text-has-badges fi-in-text fi-wrapped">
                <ul>
                    {cell.badges.map((badge) => (
                        <li key={badge.label} className="fi-in-text-item">
                            <Badge label={badge.label} palette={badge.color ? palettes[badge.color] : undefined} classes={badge.classes} />
                        </li>
                    ))}
                </ul>
            </div>
        );
    }

    if (cell.color) {
        return (
            <div {...cell.marks} className="fi-in-color fi-wrapped">
                <div className="fi-in-color-item" style={{ backgroundColor: cell.color }} />
            </div>
        );
    }

    if (cell.html) {
        return <div {...cell.marks} className={textItem} dangerouslySetInnerHTML={{ __html: cell.html }} />;
    }

    if (!cell.text) {
        return (
            <div {...cell.marks} className="fi-in-text">
                <p className="fi-in-placeholder">{empty}</p>
            </div>
        );
    }

    return (
        <div {...cell.marks} className={textItem} title={cell.title}>
            {kind === 'member' ? <RecordChip name={cell.text} image={cell.image} size="md" /> : cell.text}
        </div>
    );
}

function LinkedRecord({ record }: { record: RecordValue }) {
    const chip = <RecordChip name={record.name} image={record.avatarUrl} icon={record.icon} shape={record.avatarShape} />;
    const title = record.provenance ?? undefined;

    return record.url ? (
        <a
            href={record.url}
            title={title}
            className="-mx-1 inline-flex max-w-full items-center rounded px-1 py-0.5 text-sm text-gray-950 underline decoration-gray-300 underline-offset-2 transition-colors hover:bg-gray-100 dark:text-white dark:decoration-gray-600 dark:hover:bg-gray-800"
        >
            {chip}
        </a>
    ) : (
        <div title={title} className="inline-flex max-w-full items-center text-sm text-gray-950 dark:text-white">
            {chip}
        </div>
    );
}
