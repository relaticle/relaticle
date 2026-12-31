import { cn } from 'cn';
import { Calendar, CalendarDays, ChevronLeft, ChevronRight, Clock, EllipsisVertical, Settings } from 'lucide-react';
import { useState, type ComponentProps } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { useFrame } from '../../lib/frame';
import { useStrings } from '../../lib/strings';
import { ButtonLink } from '../ButtonLink';
import { DayCalendar } from '../DayCalendar';
import { FrameLink } from '../frame/FrameLink';
import { MeetingDialog } from '../meetings/MeetingDialog';
import { SheetBar } from '../SheetBar';
import { ToneBadge, type Tone } from '../ToneBadge';
import { block, Placeholder, quietLink, Section } from './Section';
import type { Day, DayMeeting, HomePage } from './types';
import { useDay } from './useDay';

const SHOWN = 4;
const DOTS: Record<Tone, string> = { success: 'bg-success-500', warning: 'bg-warning-500', danger: 'bg-danger-500', gray: 'bg-gray-400', info: 'bg-info-500', primary: 'bg-primary-500' };

export function Meetings({ today, urls }: { today: Day; urls: HomePage['urls'] }) {
    const t = useStrings();
    const { url } = useFrame();
    const { shown, isBusy, show, step } = useDay(today);
    const [opened, setOpened] = useState<string | null>(null);

    return (
        <Section
            icon={Calendar}
            heading={t('home.meetings.heading')}
            count={shown.items?.length}
            className="mt-14 max-sm:mt-5"
            tools={
                shown.import === null && (
                    <div className="flex shrink-0 items-center gap-1 max-sm:-mr-3 max-sm:gap-0 tablet:-mr-3 tablet:gap-0">
                        <DateButton shown={shown} today={today.day} onPick={(day) => void show(day)} />
                        <Tool aria-label={t('home.meetings.previous_day')} title={t('home.meetings.previous_day')} onClick={() => step(-1)}>
                            <ChevronLeft />
                        </Tool>
                        <Tool aria-label={t('home.meetings.next_day')} title={t('home.meetings.next_day')} onClick={() => step(1)}>
                            <ChevronRight />
                        </Tool>
                        <MoreMenu settingsUrl={urls.calendarSettings} onToday={() => void show(null)} />
                    </div>
                )
            }
        >
            <div aria-busy={isBusy} className={cn('transition-opacity', isBusy && 'opacity-60 delay-150')}>
                <Content key={shown.day} shown={shown} onOpen={setOpened} onShow={(day) => void show(day)} />
            </div>
            {opened && <MeetingDialog key={opened} url={`${url}/meetings/${opened}`} optionsUrl={`${urls.tasks}/options`} onClose={() => setOpened(null)} />}
        </Section>
    );
}

const Tool = ({ className, ...button }: ComponentProps<typeof Button>) => <Button variant="ghost" size="icon-xs" tabIndex={0} className={cn('text-gray-500 max-sm:size-11 tablet:size-11 dark:text-gray-400 [&_svg]:size-4!', className)} {...button} />;

function DateButton({ shown: { day, prefix, date }, today, onPick }: { shown: Day; today: string; onPick: (day: string) => void }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);

    return (
        <Popover open={isOpen} onOpenChange={setIsOpen}>
            <PopoverTrigger
                aria-label={t('home.meetings.pick_date', { date })}
                className="touch-target relative cursor-pointer rounded-sm px-1 py-0.5 text-xs text-gray-500 outline-none hover:text-gray-900 focus-visible:ring-2 focus-visible:ring-ring aria-expanded:text-gray-900 max-sm:min-h-11 max-sm:text-base dark:text-gray-400 dark:hover:text-white dark:aria-expanded:text-white"
            >
                <span className="max-[22.5rem]:hidden">{prefix}</span> {date}
            </PopoverTrigger>
            <PopoverContent align="end" className="w-auto">
                <SheetBar title={t('home.meetings.pick_date', { date })} onClose={() => setIsOpen(false)} className="-mx-1 -mt-1" />
                <DayCalendar
                    value={day}
                    today={today}
                    onPick={(picked) => {
                        setIsOpen(false);

                        if (picked) {
                            onPick(picked);
                        }
                    }}
                />
            </PopoverContent>
        </Popover>
    );
}

function MoreMenu({ settingsUrl, onToday }: { settingsUrl: string; onToday: () => void }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const label = t('home.meetings.more_actions');

    return (
        <DropdownMenu open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger render={<Tool aria-label={label} title={label} className="[&_svg]:size-5!" />}>
                <EllipsisVertical />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" aria-label={label} heading={<SheetBar title={t('home.meetings.heading')} onClose={() => setIsOpen(false)} />}>
                <DropdownMenuItem onClick={onToday}>
                    <CalendarDays />
                    {t('home.meetings.go_to_today')}
                </DropdownMenuItem>
                <DropdownMenuItem render={<FrameLink href={settingsUrl} />}>
                    <Settings />
                    {t('home.meetings.calendar_settings')}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function Content({ shown, onOpen, onShow }: { shown: Day; onOpen: (id: string) => void; onShow: (day: string) => void }) {
    const t = useStrings();
    const [count, setCount] = useState(SHOWN);
    const { items, next, connect } = shown;

    if (shown.import) {
        return <Importing {...shown.import} />;
    }

    if (connect) {
        return (
            <Placeholder title={t('home.meetings.disconnected.title')} text={t('home.meetings.disconnected.description')}>
                <div className="mt-4 flex flex-wrap justify-center gap-3">
                    {connect.map(({ name, label, icon, url }) => (
                        <ButtonLink key={name} variant="outline" href={url} className="h-8.5 max-sm:h-11 max-sm:w-full">
                            <span aria-hidden="true" dangerouslySetInnerHTML={{ __html: icon }} />
                            {label}
                        </ButtonLink>
                    ))}
                </div>
            </Placeholder>
        );
    }

    if (!items || items.length === 0) {
        return (
            <Placeholder title={t('home.meetings.empty.title')} text={t('home.meetings.empty.description')}>
                {next && (
                    <Button variant="outline" tabIndex={0} className="mt-4 h-8.5 max-sm:h-11" onClick={() => onShow(next)}>
                        <CalendarDays className="text-gray-400 dark:text-gray-500" />
                        {t('home.meetings.empty.next_with_meetings')}
                    </Button>
                )}
            </Placeholder>
        );
    }

    return (
        <>
            <ul className={cn(block, 'divide-y divide-(--surface-block-border)')}>
                {items.slice(0, count).map((meeting) => (
                    <Row key={meeting.id} meeting={meeting} onOpen={() => onOpen(meeting.id)} />
                ))}
            </ul>
            {items.length > count && (
                <button type="button" className={cn(quietLink, 'mt-1 w-full py-2 tablet:min-h-11')} onClick={() => setCount(count + SHOWN)}>
                    {t('home.meetings.load_more')}
                </button>
            )}
        </>
    );
}

function Row({ meeting: { title, tone, at, time, isAllDay, isNow, isPast }, onOpen }: { meeting: DayMeeting; onOpen: () => void }) {
    const t = useStrings();
    const TimeIcon = isAllDay ? CalendarDays : Clock;

    return (
        <li>
            <button
                type="button"
                aria-label={t('home.meetings.open_named', { title })}
                className="flex w-full cursor-pointer items-center gap-3 px-4 py-3 text-left outline-none transition hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset max-sm:min-h-13 max-sm:flex-wrap max-sm:gap-y-0 max-sm:py-2 dark:hover:bg-white/5"
                onClick={onOpen}
            >
                <span aria-hidden="true" className="flex size-4 shrink-0 items-center justify-center">
                    <span className={cn('size-1.5 rounded-full', DOTS[tone])} />
                </span>
                <span title={title} className={cn('min-w-0 flex-1 truncate text-sm max-sm:text-base', isPast ? 'text-gray-400 line-through dark:text-gray-500' : 'text-gray-900 dark:text-white')}>
                    {title}
                </span>
                <time dateTime={at} className="inline-flex shrink-0 items-center gap-1.5 text-xs text-gray-500 max-sm:basis-full max-sm:pl-7 max-sm:text-sm dark:text-gray-400">
                    <TimeIcon className="size-3.5 shrink-0 text-gray-400 max-sm:hidden dark:text-gray-500" />
                    <span className="whitespace-nowrap tabular-nums">{time}</span>
                    {isNow && <ToneBadge tone="primary">{t('home.meetings.happening_now')}</ToneBadge>}
                </time>
            </button>
        </li>
    );
}

function Importing({ title, description, counts, percent }: NonNullable<Day['import']>) {
    return (
        <Placeholder title={title} text={description} aria-busy aria-live="polite">
            {counts.length > 0 && (
                <div className="mt-3 space-y-0.5 text-xs text-gray-500 dark:text-gray-400">
                    {counts.map((text) => (
                        <p key={text}>{text}</p>
                    ))}
                </div>
            )}
            <div
                role="progressbar"
                aria-label={title}
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={percent ?? undefined}
                className="mx-auto mt-6 h-1 max-w-xs overflow-hidden rounded-full bg-gray-200 dark:bg-white/10"
            >
                <div className={cn('h-full rounded-full bg-primary-600', percent === null ? 'w-1/3 animate-pulse' : 'transition-[width] duration-500 ease-out')} style={percent === null ? undefined : { width: `${percent}%` }} />
            </div>
        </Placeholder>
    );
}
