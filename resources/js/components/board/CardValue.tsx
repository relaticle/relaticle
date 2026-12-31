import { cn } from 'cn';
import { Calendar, Check, CircleCheck, CircleX, Flag, ListChecks, TriangleAlert } from 'lucide-react';
import { ValueBadge } from '../table/CellValue';
import { RecordChip } from '../table/RecordChip';
import type { Palettes } from '../table/types';
import { useStrings } from '../../lib/strings';
import { Face } from '../meetings/Faces';
import type { CardAttribute, CardCell } from './types';

type Props = { cell: CardCell; look: CardAttribute['look']; palettes: Palettes };

const small = 'inline-flex min-h-5 min-w-0 max-w-full items-center gap-1 text-xs tabular-nums wrap-anywhere [&_svg]:size-3.5 [&_svg]:shrink-0';
const quiet = 'text-gray-500 dark:text-gray-400';

export const isEmpty = (cell?: CardCell) => !cell || Object.values(cell).every((value) => value === undefined || value === null || value === '' || (Array.isArray(value) && value.length === 0));

// One attribute on a card.
export function CardValue({ cell, look, palettes }: Props) {
    const t = useStrings();

    switch (look) {
        case 'company':
        case 'contact':
        case 'records':
        case 'linked':
            return (
                <span className={cn(small, quiet, 'flex-wrap')}>
                    {cell.records?.map((record) => <RecordChip key={record.id} name={record.name} image={record.avatarUrl} icon={record.icon} shape={record.avatarShape} />)}
                </span>
            );
        case 'assignees':
            return (
                <span className="flex items-center -space-x-1.5">
                    {cell.records?.map(({ id, name, avatarUrl }) => avatarUrl && <Face key={id} src={avatarUrl} alt={name} className="relative size-5" />)}
                </span>
            );
        case 'description':
            return <p className="line-clamp-2 text-[0.8125rem]/4.5 wrap-anywhere text-gray-600 dark:text-gray-400">{cell.text}</p>;
        case 'checklist':
            return (
                <span title={cell.title} className={cn(small, cell.done ? 'text-success-600 dark:text-success-400' : quiet)}>
                    {cell.done ? <CircleCheck /> : <ListChecks />}
                    {cell.text}
                </span>
            );
        case 'deadline':
            return cell.late ? (
                <span className={cn(small, 'rounded-md bg-danger-50 px-1.5 font-medium text-danger-700 dark:bg-danger-400/10 dark:text-danger-400')}>
                    <TriangleAlert />
                    {cell.text}
                </span>
            ) : (
                <span className={cn(small, quiet)}>
                    <Calendar />
                    {cell.text}
                </span>
            );
        case 'flag': {
            const [badge] = cell.badges ?? [];
            const palette = badge?.color ? palettes[badge.color] : undefined;

            return (
                <span style={palette} className={cn(small, palette ? 'text-(--text) dark:text-(--dark-text)' : quiet)}>
                    <Flag />
                    {badge?.label ?? cell.text}
                </span>
            );
        }
        case 'amount':
            return <span className={cn(small, 'font-semibold')}>{cell.text}</span>;
        case 'badges':
            return (
                <span className="flex min-w-0 flex-wrap items-center gap-1">
                    {cell.badges?.map(({ label, color }) => <ValueBadge key={label} label={label} palette={color ? palettes[color] : undefined} />)}
                </span>
            );
        case 'checkbox':
            return (
                <span className={cn(small, cell.checked ? 'text-success-600 dark:text-success-400' : quiet)}>
                    {cell.checked ? <Check /> : <CircleX />}
                    <span className="sr-only">{t(cell.checked ? 'ui.yes' : 'ui.no')}</span>
                </span>
            );
        case 'color':
            return <span className="size-5 rounded-md ring-1 ring-gray-950/10 dark:ring-white/20" style={{ backgroundColor: cell.color }} />;
        case 'links':
            return (
                <span className={cn(small, 'flex-wrap')}>
                    {cell.links?.map(({ href, label, external }) => (
                        <a key={href} href={href} target={external ? '_blank' : undefined} rel={external ? 'noopener noreferrer' : undefined} draggable={false} className="relative z-1 truncate text-primary-600 hover:underline dark:text-primary-400">
                            {label}
                        </a>
                    ))}
                </span>
            );
        default:
            return (
                <span title={cell.title} className={cn(small, look === 'caption' && quiet)}>
                    {cell.text}
                </span>
            );
    }
}
