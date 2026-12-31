import { ChevronDown, ExternalLink, Link, MapPin, Plus, Unlink, Video, X } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuGroup, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import type { Question } from '../../lib/ask';
import { request } from '../../lib/http';
import { tellRelatedChanged, useRelated } from '../../lib/related';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';
import { ButtonLink } from '../ButtonLink';
import { SheetBar } from '../SheetBar';
import { PathIcon } from '../PathIcon';
import { QuestionDialog } from '../Questions';
import { Skeleton } from '../record/layout';
import { LoadFailed } from '../record/Message';
import { ToneBadge } from '../ToneBadge';
import { Face } from './Faces';
import { LinkDialog } from './LinkDialog';
import type { Answer, LinkedRecord, Meeting } from './types';

const ANSWERS: Answer[] = ['accepted', 'tentative', 'declined'];
const link = 'text-primary underline-offset-2 hover:underline';

// Opened from the page of a record, the meeting closes once it is unlinked from that record.
type Props = { url: string; optionsUrl: string; openRecord?: string; onClose: () => void };

export function MeetingDialog({ url, optionsUrl, openRecord, onClose }: Props) {
    const t = useStrings();
    const { answer: meeting, status, read } = useRelated<Meeting>(url);
    const [question, setQuestion] = useState<Question | null>(null);
    const [isLinking, setIsLinking] = useState(false);

    const send = async (path: string, method: 'PUT' | 'DELETE', body: object) => {
        showToast(await request<Toast>(`${url}/${path}`, { method, body }));
        tellRelatedChanged();
    };

    const respond = (answer: Answer) => {
        if (answer === 'declined') {
            setQuestion({
                title: t('meeting.actions.rsvp.declined.heading'),
                body: t('meeting.actions.rsvp.declined.description'),
                submit: t('meeting.actions.rsvp.declined.label'),
                tone: 'danger',
                run: () => send('answer', 'PUT', { answer }),
            });
        } else {
            send('answer', 'PUT', { answer }).catch(tellFailure);
        }
    };

    const askToUnlink = ({ entity, id, name }: LinkedRecord) =>
        setQuestion({
            title: t('meeting.actions.unlink_record.heading', { name }),
            body: t('meeting.actions.unlink_record.description'),
            submit: t('meeting.actions.unlink_record.submit'),
            tone: 'danger',
            run: async () => {
                await send('links', 'DELETE', { entity, id });

                if (id === openRecord) {
                    onClose();
                }
            },
        });

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent showCloseButton={false} aria-busy={status === 'loading'} className="max-h-[calc(100dvh-2rem)] grid-rows-[auto_minmax(0,1fr)] gap-0 p-0 sm:max-w-4xl">
                <DialogHeader className="px-6 pt-6 pr-14 pb-4 max-sm:px-4 max-sm:pt-4">
                    <DialogTitle className={`leading-snug font-semibold ${meeting?.isPast ? 'text-muted-foreground line-through' : ''}`}>{meeting?.title ?? t('meeting.view.heading')}</DialogTitle>
                    <DialogClose render={<Button variant="ghost" size="icon-lg" tabIndex={0} aria-label={t('ui.close')} className="absolute top-3 right-3 text-muted-foreground max-sm:top-1.5 max-sm:right-1.5 max-sm:size-11" />}>
                        <X />
                    </DialogClose>
                </DialogHeader>
                <div className="flex flex-col gap-6 overflow-y-auto px-6 pb-6 max-sm:px-4">
                    {meeting && (
                        <>
                            <When meeting={meeting} onRespond={respond} />
                            <Place place={meeting.place} />
                            <div className="grid items-start gap-6 lg:grid-cols-5">
                                <Attendees attendees={meeting.attendees} />
                                <LinkedRecords meeting={meeting} onLink={() => setIsLinking(true)} onUnlink={askToUnlink} />
                            </div>
                            {meeting.description && (
                                <Card title={t('meeting.sections.description.heading')}>
                                    <div className="prose prose-sm max-w-none break-words dark:prose-invert" dangerouslySetInnerHTML={{ __html: meeting.description }} />
                                </Card>
                            )}
                        </>
                    )}
                    {!meeting && (status === 'failed' ? <LoadFailed onRetry={read} /> : <Skeleton rows={6} />)}
                </div>
                {question && <QuestionDialog question={question} onClose={() => setQuestion(null)} />}
                {isLinking && <LinkDialog url={url} optionsUrl={optionsUrl} onClose={() => setIsLinking(false)} />}
            </DialogContent>
        </Dialog>
    );
}

function When({ meeting: { month, day, time, response, canRespond, joinUrl }, onRespond }: { meeting: Meeting; onRespond: (answer: Answer) => void }) {
    const t = useStrings();
    const bar = (
        <span aria-hidden="true" className="font-normal text-gray-300 dark:text-gray-600">
            |
        </span>
    );
    const isOver = [time.end_time, time.end_date].some(Boolean);

    return (
        <div className="flex items-center gap-4 max-sm:flex-col max-sm:items-stretch">
            <div className="flex min-w-0 flex-1 items-center gap-3">
                <div aria-hidden="true" className="flex w-12 shrink-0 flex-col items-center rounded-lg border py-1.5 text-[10px]/3">
                    <span className="font-medium text-muted-foreground uppercase">{month}</span>
                    <span className="text-xl/6 font-semibold">{day}</span>
                </div>
                <div className="min-w-0 flex-1">
                    <time dateTime={time.datetime} className="flex flex-wrap items-center gap-x-1.5 text-sm/5 font-medium">
                        <span>{time.start_date}</span>
                        {time.start_time && (
                            <>
                                {bar}
                                <span>{time.start_time}</span>
                            </>
                        )}
                        {isOver && (
                            <span aria-hidden="true" className="font-normal text-muted-foreground">
                                →
                            </span>
                        )}
                        {time.end_time && <span>{time.end_time}</span>}
                        {time.duration && <span className="font-normal text-muted-foreground">({time.duration})</span>}
                        {time.end_date && time.end_time && bar}
                        {time.end_date && <span>{time.end_date}</span>}
                        {time.all_day && <span className="font-normal text-muted-foreground">({t('meeting.time.all_day')})</span>}
                    </time>
                    <p className="mt-0.5 text-xs/4 text-muted-foreground">{[time.relative, time.timezone].filter(Boolean).join(' · ')}</p>
                </div>
            </div>
            <div className="flex items-center gap-3 max-sm:*:flex-1">
                {joinUrl && (
                    <ButtonLink size="sm" className="max-sm:h-11" href={joinUrl} target="_blank" rel="noopener noreferrer">
                        <Video />
                        {t('meeting.actions.join.label')}
                    </ButtonLink>
                )}
                {canRespond ? <AnswerMenu response={response} onRespond={onRespond} /> : <ToneBadge tone={response.tone}>{response.label}</ToneBadge>}
            </div>
        </div>
    );
}

function AnswerMenu({ response, onRespond }: { response: Meeting['response']; onRespond: (answer: Answer) => void }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const label = t('meeting.actions.rsvp.label');

    return (
        <DropdownMenu open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger render={<Button variant="outline" size="sm" tabIndex={0} aria-label={`${label}: ${response.label}`} className="max-sm:h-11" />}>
                <ToneDot tone={response.tone} />
                {response.label}
                <ChevronDown />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" aria-label={label} heading={<SheetBar title={label} onClose={() => setIsOpen(false)} />}>
                <DropdownMenuGroup>
                    {ANSWERS.map((answer) => (
                        <DropdownMenuItem key={answer} disabled={answer === response.value} variant={answer === 'declined' ? 'destructive' : 'default'} onClick={() => onRespond(answer)}>
                            {t(`meeting.actions.rsvp.${answer}.label`)}
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

const DOTS: Record<Meeting['response']['tone'], string> = { success: 'bg-emerald-500', warning: 'bg-amber-500', danger: 'bg-red-500', gray: 'bg-gray-400', info: 'bg-blue-500', primary: 'bg-primary' };

const ToneDot = ({ tone }: Pick<Meeting['response'], 'tone'>) => <span aria-hidden="true" className={`size-2 rounded-full ${DOTS[tone]}`} />;

function Place({ place: { location, location_url, calendar_url } }: Pick<Meeting, 'place'>) {
    const t = useStrings();

    if (!location && !calendar_url) {
        return null;
    }

    return (
        <div className="flex min-w-0 items-center gap-4 border-y py-2.5 text-sm/5 text-muted-foreground">
            {location && (
                <span className="flex min-w-0 flex-1 items-center gap-2">
                    <MapPin className="size-4 shrink-0" />
                    {location_url ? (
                        <a href={location_url} target="_blank" rel="noopener noreferrer" className={`truncate ${link}`}>
                            {location}
                        </a>
                    ) : (
                        <span title={location} className="truncate">
                            {location}
                        </span>
                    )}
                </span>
            )}
            {calendar_url && (
                <a href={calendar_url} target="_blank" rel="noopener noreferrer" className={`inline-flex shrink-0 items-center gap-1 ${link}`}>
                    {t('meeting.fields.html_link.label')}
                    <ExternalLink className="size-3.5" />
                </a>
            )}
        </div>
    );
}

function Card({ title, count, action, className = '', children }: { title: string; count?: number; action?: ReactNode; className?: string; children: ReactNode }) {
    return (
        <section className={`rounded-lg border ${className}`}>
            <header className="flex min-h-11 items-center gap-2 border-b px-4">
                <h3 className="text-sm font-semibold">{title}</h3>
                {count !== undefined && <span className="text-xs text-muted-foreground tabular-nums">{count}</span>}
                <span className="ml-auto">{action}</span>
            </header>
            <div className="px-4 py-2">{children}</div>
        </section>
    );
}

function Attendees({ attendees }: Pick<Meeting, 'attendees'>) {
    const t = useStrings();

    return (
        <Card title={t('meeting.sections.participants.heading')} count={attendees.length} className="lg:col-span-3">
            {attendees.length === 0 && <p className="py-2 text-sm text-muted-foreground">{t('meeting.sections.participants.empty')}</p>}
            <ul>
                {attendees.map(({ name, email, image, isHost, response, url }, index) => (
                    <li key={index} className="flex items-center gap-3 py-2">
                        <Face src={image} />
                        <div className="min-w-0 flex-1">
                            <div className="flex items-center gap-2 text-sm/5 font-medium">
                                {url ? (
                                    <a href={url} className="truncate hover:text-primary hover:underline">
                                        {name}
                                    </a>
                                ) : (
                                    <span className="truncate">{name}</span>
                                )}
                                {isHost && <ToneBadge tone="gray">{t('meeting.attendees.host')}</ToneBadge>}
                            </div>
                            {email && <p className="truncate text-xs/4 text-muted-foreground">{email}</p>}
                        </div>
                        {response && <ToneBadge tone={response.tone}>{response.label}</ToneBadge>}
                    </li>
                ))}
            </ul>
        </Card>
    );
}

function LinkedRecords({ meeting: { linked, canLink }, onLink, onUnlink }: { meeting: Meeting; onLink: () => void; onUnlink: (record: LinkedRecord) => void }) {
    const t = useStrings();
    const linkLabel = t('meeting.actions.link_records.label');

    return (
        <Card
            title={t('meeting.sections.linked_records.heading')}
            count={linked.length}
            className="lg:col-span-2"
            action={
                canLink &&
                linked.length > 0 && (
                    <Button variant="link" size="sm" tabIndex={0} className="px-0" onClick={onLink}>
                        <Plus />
                        {linkLabel}
                    </Button>
                )
            }
        >
            {linked.length === 0 && (
                <div className="flex flex-col items-center gap-1 py-6 text-center">
                    <Link className="mb-2 size-5 text-muted-foreground" />
                    <p className="text-sm font-medium">{t('meeting.sections.linked_records.empty.heading')}</p>
                    <p className="text-sm text-muted-foreground">{t('meeting.sections.linked_records.empty.description')}</p>
                    {canLink && (
                        <Button variant="outline" size="sm" tabIndex={0} className="mt-3 max-sm:h-11" onClick={onLink}>
                            <Plus />
                            {linkLabel}
                        </Button>
                    )}
                </div>
            )}
            <ul className="divide-y">
                {linked.map((record) => (
                    <li key={record.id} className="group flex items-center gap-3 py-2">
                        <span className="flex size-7 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground">
                            <PathIcon d={record.icon} className="size-4" />
                        </span>
                        <div className="min-w-0 flex-1">
                            {record.url ? (
                                <a href={record.url} title={record.name} className="block truncate text-sm/5 font-medium hover:text-primary hover:underline">
                                    {record.name}
                                </a>
                            ) : (
                                <span className="block truncate text-sm/5 font-medium">{record.name}</span>
                            )}
                            <span className="block text-xs/4 text-muted-foreground">{record.kind}</span>
                        </div>
                        {canLink && (
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                tabIndex={0}
                                aria-label={t('meeting.actions.unlink_record.label', { name: record.name })}
                                title={t('meeting.actions.unlink_record.label', { name: record.name })}
                                className="text-muted-foreground opacity-0 group-hover:opacity-100 focus-visible:opacity-100 max-sm:size-11 max-sm:opacity-100 [@media(hover:none)]:opacity-100"
                                onClick={() => onUnlink(record)}
                            >
                                <Unlink />
                            </Button>
                        )}
                    </li>
                ))}
            </ul>
        </Card>
    );
}
