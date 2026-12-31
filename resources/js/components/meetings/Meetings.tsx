import { Calendar, EllipsisVertical, Eye, Funnel, Link, ShieldCheck, Unlink } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuGroup, DropdownMenuItem, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ask } from '../../lib/ask';
import { request } from '../../lib/http';
import { optionsUrl, tellRelatedChanged } from '../../lib/related';
import { useIsPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { showToast, type Toast } from '../../lib/toast';
import { SheetBar } from '../SheetBar';
import { headLook, LoadingList, LoadingRows, PAGE_SIZES, SortableHead, TabBar, useListing } from '../record/listing';
import { LoadFailed, Message } from '../record/Message';
import type { RecordPage, RecordTab } from '../record/types';
import { Pagination } from '../table/Pagination';
import { ToneBadge } from '../ToneBadge';
import { Faces } from './Faces';
import { LinkDialog } from './LinkDialog';
import { MeetingDialog } from './MeetingDialog';
import type { MeetingRow, MeetingRows } from './types';

type Props = { record: RecordPage['record']; tab: RecordTab; can: RecordPage['can'] };

export function Meetings({ record, tab, can }: Props) {
    const t = useStrings();
    const isPhone = useIsPhone();
    const url = `${record.url}/meetings`;
    const { asked, change, rows, status, read } = useListing<MeetingRows>(url, 'meetingsRelationManagerPage', { column: 'starts_at', direction: 'desc' });
    const [opened, setOpened] = useState<string | null>(null);
    const [linking, setLinking] = useState<string | null>(null);

    const askToUnlink = (meeting: MeetingRow) =>
        ask({
            title: t('meetings.actions.unlink_from_record.label'),
            submit: t('meeting.actions.unlink_record.submit'),
            tone: 'danger',
            run: async () => {
                showToast(await request<Toast>(`${url}/${meeting.id}/links`, { method: 'DELETE', body: { entity: record.entity, id: record.id } }));
                tellRelatedChanged();
            },
        });

    const menuOf = (meeting: MeetingRow) => (
        <RowMenu onView={() => setOpened(meeting.id)} onLink={can.linkMeetings ? () => setLinking(meeting.id) : undefined} onUnlink={rows?.canUnlink ? () => askToUnlink(meeting) : undefined} />
    );

    return (
        <div data-slot="meetings" className="flex flex-col max-sm:-mx-4">
            <TabBar label={tab.label} onSearch={(search) => change({ search, page: 1 })} filter={<WhenFilter when={asked.when} onChange={(when) => change({ when, page: 1 })} />} />
            {isPhone ? (
                <List label={tab.label} rows={rows} isLoading={status === 'loading'} onOpen={setOpened} menuOf={menuOf} />
            ) : (
                <Table aria-label={tab.label} aria-busy={status === 'loading'} className={rows && status === 'loading' ? 'opacity-60' : ''}>
                    <TableHeader>
                        <TableRow className="hover:bg-transparent">
                            <TableHead className={`${headLook} pl-6`}>{t('meetings.columns.title.label')}</TableHead>
                            <SortableHead name="starts_at" label={t('meetings.columns.starts_at.label')} sort={asked.sort} onSort={(sort) => change({ sort })} />
                            <TableHead className={headLook}>{t('meetings.columns.attendees_count.label')}</TableHead>
                            <TableHead className={headLook}>{t('meetings.columns.status.label')}</TableHead>
                            <TableHead className={headLook}>{t('meetings.columns.response_status.label')}</TableHead>
                            <TableHead className="h-9 w-14">
                                <span className="sr-only">{t('ui.actions')}</span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows?.data.map((meeting) => (
                            <TableRow key={meeting.id} className="cursor-pointer border-border *:border-r *:px-3 *:py-2 *:first:pl-6 *:last:border-0 *:last:py-0 *:last:pr-4 *:last:pl-1" onClick={() => setOpened(meeting.id)}>
                                <TableCell className="max-w-80">
                                    <button type="button" tabIndex={0} className="block max-w-full cursor-pointer truncate rounded-sm text-left outline-none focus-visible:ring-2 focus-visible:ring-ring">
                                        {meeting.title}
                                    </button>
                                </TableCell>
                                <TableCell>{meeting.time}</TableCell>
                                <TableCell>
                                    <Faces attendees={meeting.attendees} />
                                </TableCell>
                                <TableCell>
                                    <ToneBadge tone={meeting.status.tone}>{meeting.status.label}</ToneBadge>
                                </TableCell>
                                <TableCell>
                                    <ToneBadge tone={meeting.response.tone}>{meeting.response.label}</ToneBadge>
                                </TableCell>
                                <TableCell onClick={(event) => event.stopPropagation()}>{menuOf(meeting)}</TableCell>
                            </TableRow>
                        ))}
                        {!rows && status === 'loading' && <LoadingRows columns={5} />}
                    </TableBody>
                </Table>
            )}
            {status === 'failed' && !rows && <LoadFailed onRetry={read} />}
            {rows?.data.length === 0 &&
                (rows.hidden ? <Message icon={<ShieldCheck className="size-5" />} heading={rows.hidden.heading} text={rows.hidden.description} /> : <Message icon={<Calendar className="size-5" />} heading={t('ui.no_meetings')} />)}
            {rows && rows.total > 0 && <Pagination rows={rows} sizes={PAGE_SIZES} perPage={asked.perPage} onPage={(page) => change({ page })} onPerPage={(perPage) => change({ perPage, page: 1 })} />}
            {opened && <MeetingDialog key={opened} url={`${url}/${opened}`} optionsUrl={optionsUrl(record.url)} openRecord={record.id} onClose={() => setOpened(null)} />}
            {linking && <LinkDialog url={`${url}/${linking}`} optionsUrl={optionsUrl(record.url)} onClose={() => setLinking(null)} />}
        </div>
    );
}

function WhenFilter({ when, onChange }: { when: string; onChange: (when: string) => void }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);

    return (
        <DropdownMenu open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger render={<Button variant="ghost" size="icon-lg" tabIndex={0} aria-label={t('ui.filter')} title={t('ui.filter')} className="relative text-muted-foreground max-sm:size-11" />}>
                <Funnel />
                {when && <span className="absolute top-1.5 right-1.5 size-2 rounded-full bg-primary" />}
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" aria-label={t('ui.filter')} heading={<SheetBar title={t('ui.filter')} onClose={() => setIsOpen(false)} />}>
                <DropdownMenuRadioGroup value={when} onValueChange={onChange}>
                    <DropdownMenuRadioItem closeOnClick value="">{t('ui.all')}</DropdownMenuRadioItem>
                    <DropdownMenuRadioItem closeOnClick value="upcoming">{t('meetings.filters.upcoming.label')}</DropdownMenuRadioItem>
                    <DropdownMenuRadioItem closeOnClick value="past">{t('meetings.filters.past.label')}</DropdownMenuRadioItem>
                </DropdownMenuRadioGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function RowMenu({ onView, onLink, onUnlink }: { onView: () => void; onLink?: () => void; onUnlink?: () => void }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);

    return (
        <DropdownMenu open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger render={<Button variant="ghost" size="icon-lg" tabIndex={0} aria-label={t('ui.actions')} title={t('ui.actions')} className="text-muted-foreground max-sm:size-11" />}>
                <EllipsisVertical />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" aria-label={t('ui.actions')} heading={<SheetBar title={t('ui.actions')} onClose={() => setIsOpen(false)} />}>
                <DropdownMenuGroup>
                    <DropdownMenuItem onClick={onView}>
                        <Eye />
                        {t('ui.view')}
                    </DropdownMenuItem>
                    {onLink && (
                        <DropdownMenuItem onClick={onLink}>
                            <Link />
                            {t('meetings.actions.link_to_record.label')}
                        </DropdownMenuItem>
                    )}
                    {onUnlink && (
                        <DropdownMenuItem variant="destructive" onClick={onUnlink}>
                            <Unlink />
                            {t('meetings.actions.unlink_from_record.label')}
                        </DropdownMenuItem>
                    )}
                </DropdownMenuGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

type ListProps = { label: string; rows: MeetingRows | null; isLoading: boolean; onOpen: (id: string) => void; menuOf: (meeting: MeetingRow) => React.ReactNode };

function List({ label, rows, isLoading, onOpen, menuOf }: ListProps) {
    if (!rows) {
        return isLoading ? <LoadingList /> : null;
    }

    return (
        <ul aria-label={label} aria-busy={isLoading} className="flex flex-col border-t">
            {rows.data.map((meeting) => (
                <li key={meeting.id} className="relative flex min-h-16 items-center border-b pr-1 pl-4 active:bg-muted">
                    <div className="min-w-0 flex-1 py-2.5">
                        <button type="button" className="block w-full truncate text-left text-base/6 font-medium outline-none after:absolute after:inset-0 focus-visible:after:ring-2 focus-visible:after:ring-ring focus-visible:after:ring-inset" onClick={() => onOpen(meeting.id)}>
                            {meeting.title}
                        </button>
                        <p className="truncate text-sm/5 text-muted-foreground">
                            {meeting.time}
                            <span className="mx-1.5">·</span>
                            {meeting.response.label}
                        </p>
                    </div>
                    <span className="z-1 shrink-0">{menuOf(meeting)}</span>
                </li>
            ))}
        </ul>
    );
}
