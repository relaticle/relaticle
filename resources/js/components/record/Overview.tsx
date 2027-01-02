import { Calendar, Check, History, Plus } from 'lucide-react';
import { useId, useState, type ReactNode } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { openForm } from '../../lib/record-form';
import { completeTask, tickUrl } from '../../lib/related';
import { useIsPhone } from '../../lib/screen';
import { fieldUrl, saveField } from '../../lib/record-field';
import { useStrings } from '../../lib/strings';
import { tellFailure, tellProblem } from '../../lib/toast';
import { PathIcon } from '../PathIcon';
import { DetailValue, Highlight } from './Entry';
import { cardLook, Skeleton } from './layout';
import { Timeline } from './Timeline';
import type { ActivityEntry, Detail, Due, NextTask, Person, RecordPage, RelatedItem, RelatedSection } from './types';

const NEXT_TASK = 'next_task';
const ACTIVITY_TAB = '0';

const openTask = (id: string) => openForm({ entity: 'task', record: id });

export type OverviewPage = Pick<RecordPage, 'record' | 'can' | 'details' | 'highlights' | 'nextTask' | 'activity' | 'related' | 'hasEmail'>;

type Props = { page: OverviewPage; onTab: (key: string) => void; onAllDetails?: () => void; canMove?: boolean };

export function Overview({ page, onTab, onAllDetails, canMove = false }: Props) {
    const { nextTask, activity, related, hasEmail } = page;
    const t = useStrings();

    return (
        <div className="flex flex-col gap-6 pt-5 pb-6 sm:px-6 sm:pb-8">
            {nextTask && <PhoneNextTask key={nextTask.id} task={nextTask} record={page.record} />}
            <Highlights page={page} onAllDetails={onAllDetails} canMove={canMove} />
            <Block heading={t('record.overview.activity')} isMain end={<ViewAll onClick={() => onTab(ACTIVITY_TAB)} />}>
                {activity ? <Activity entries={activity} /> : <Skeleton rows={3} inCard />}
            </Block>
            {related
                ? related.map((section) => <Related key={section.label} record={page.record} section={section} onTab={onTab} />)
                : ['notes', 'tasks', ...(hasEmail ? ['emails'] : []), 'opportunities'].map((name) => (
                      <Block key={name} heading={t(`record.overview.${name}`)} className={name === 'opportunities' ? 'sm:hidden' : 'max-sm:hidden'}>
                          <Skeleton rows={2} inCard />
                      </Block>
                  ))}
        </div>
    );
}

type BlockProps = { heading: string; count?: string; end?: ReactNode; isMain?: boolean; className?: string; children: ReactNode };

function Block({ heading, count, end, isMain = false, className, children }: BlockProps) {
    const id = useId();

    return (
        <section aria-labelledby={id} className={className}>
            <header className={cn('mb-3 flex min-h-7 items-center justify-between gap-3 max-sm:mb-2', isMain && 'mb-2.5 min-h-6 max-sm:mb-4.5')}>
                <h2 id={id} className="flex min-w-0 items-center gap-2 text-sm font-medium text-gray-600 dark:text-gray-400">
                    {heading}
                    {count !== undefined && <span className="min-w-5 rounded px-1 text-center text-xs font-medium ring-1 ring-gray-950/10 dark:text-gray-300 dark:ring-white/10">{count}</span>}
                </h2>
                {end && <div className="flex shrink-0 items-center gap-1 max-sm:-my-2">{end}</div>}
            </header>
            {children}
        </section>
    );
}

function ViewAll({ onClick }: { onClick: () => void }) {
    const t = useStrings();

    return (
        <Button variant="ghost" className="h-7 rounded-md px-2 font-normal text-muted-foreground max-sm:h-11" onClick={onClick}>
            {t('record.overview.view_all')}
        </Button>
    );
}

const DUE_TONES: Record<string, string> = { today: 'text-warning-700 dark:text-warning-400', overdue: 'text-danger-600 dark:text-danger-400' };

function DueDate({ due, children }: { due: Due; children?: ReactNode }) {
    return (
        <span className={cn('inline-flex shrink-0 items-center gap-1 text-sm font-normal text-muted-foreground tabular-nums', DUE_TONES[due.tone])}>
            {children}
            {due.label}
        </span>
    );
}

function PhoneNextTask({ task, record }: { task: NextTask; record: RecordPage['record'] }) {
    const t = useStrings();
    const [isDone, setIsDone] = useState(false);

    const complete = () => {
        setIsDone(true);
        completeTask(tickUrl(record.url, task.id), t).catch(() => {
            setIsDone(false);
            tellFailure();
        });
    };

    return (
        <section className="sm:hidden">
            <h2 className="mb-2 text-sm font-medium text-gray-600 dark:text-gray-400">{t('record.phone.next_task')}</h2>
            <div className={cn(cardLook, 'flex min-h-16 items-center', isDone && 'opacity-50')}>
                {task.canTick && (
                    <button
                        type="button"
                        role="checkbox"
                        aria-checked={isDone}
                        disabled={isDone}
                        aria-label={t('record.phone.complete', { name: task.title })}
                        className="group/tick -mr-4 flex size-14 shrink-0 items-center justify-center outline-none"
                        onClick={complete}
                    >
                        <span className="flex size-6 items-center justify-center rounded-full border-2 border-gray-300 text-transparent group-focus-visible/tick:ring-2 group-focus-visible/tick:ring-ring group-aria-checked/tick:border-primary-600 group-aria-checked/tick:bg-primary-600 group-aria-checked/tick:text-white dark:border-gray-600">
                            <Check className="size-3.5" />
                        </span>
                    </button>
                )}
                <button
                    type="button"
                    className="flex min-h-16 min-w-0 flex-1 items-center gap-3 px-4 py-2 text-left outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset active:bg-muted"
                    onClick={() => openTask(task.id)}
                >
                    <span className="min-w-0 flex-1">
                        <span className="line-clamp-2 text-base/6 font-medium wrap-anywhere">{task.title}</span>
                        {task.assignee && <span className="block truncate text-sm/5 text-muted-foreground">{task.assignee}</span>}
                    </span>
                    {task.due && <DueDate due={task.due} />}
                </button>
            </div>
        </section>
    );
}

function Highlights({ page, onAllDetails, canMove }: Pick<Props, 'page' | 'onAllDetails' | 'canMove'>) {
    const t = useStrings();
    const isPhone = useIsPhone();
    const { record, highlights, details, nextTask, can } = page;
    const shown = highlights.map((highlight) => (typeof highlight === 'string' ? details.fields.find((detail) => detail.name === highlight) : highlight)).filter((detail) => detail !== undefined);

    // A bar is too thin for a thumb, so a phone moves the record with a button of its own.
    const mover = ({ field, seen }: Detail) =>
        canMove && can.update && !isPhone && field && seen
            ? async (stage: string) => {
                  await saveField(fieldUrl(record.url, field), stage, seen).catch(tellProblem);
              }
            : undefined;

    return (
        <Block heading={t(isPhone ? 'record.sections.details' : 'record.overview.highlights')} isMain>
            <div className="max-sm:overflow-hidden max-sm:rounded-xl max-sm:bg-(--surface-block-bg) max-sm:ring-1 max-sm:ring-(--surface-block-border)">
                <dl className="grid gap-2.5 max-sm:gap-0 sm:grid-cols-2 xl:grid-cols-3">
                    {shown.map((detail) =>
                        detail.name === NEXT_TASK ? (
                            <Highlight key={detail.name} label={detail.label} icon={detail.icon} className="max-sm:hidden">
                                <NextTaskValue task={nextTask} />
                            </Highlight>
                        ) : (
                            <Highlight key={detail.name} label={detail.label} icon={detail.icon}>
                                <DetailValue detail={detail} palettes={details.palettes} placeholder={detail.name === 'last_interaction_at' ? t('record.overview.no_interaction') : undefined} onStage={mover(detail)} />
                            </Highlight>
                        ),
                    )}
                </dl>
                {onAllDetails && (
                    <button
                        type="button"
                        tabIndex={0}
                        aria-haspopup="dialog"
                        className="flex h-12 w-full items-center px-4 text-left text-base font-medium text-primary-600 outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset active:bg-muted sm:hidden dark:text-primary-400"
                        onClick={onAllDetails}
                    >
                        {t(can.update ? 'record.phone.all_details' : 'record.phone.read_details')}
                    </button>
                )}
            </div>
        </Block>
    );
}

function NextTaskValue({ task }: { task: NextTask | null }) {
    const t = useStrings();

    if (!task) {
        return <span className="font-normal text-gray-500 dark:text-gray-400">{t('record.overview.no_next_task')}</span>;
    }

    return (
        <button
            type="button"
            tabIndex={0}
            className="touch-target relative -mx-1.5 -my-1 flex w-[calc(100%+0.75rem)] flex-col items-start gap-0.5 rounded-md px-1.5 py-1 text-left outline-none hover:bg-(--surface-row-hover-bg) focus-visible:ring-2 focus-visible:ring-ring"
            onClick={() => openTask(task.id)}
        >
            <span className="w-full truncate">{task.title}</span>
            {task.due && <DueDate due={task.due} />}
        </button>
    );
}

function Empty({ icon, children }: { icon: ReactNode; children: ReactNode }) {
    return (
        <div className="flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-(--surface-block-border) px-4 py-6 text-center text-sm text-muted-foreground">
            <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-400 dark:bg-white/5 dark:text-gray-500">{icon}</span>
            {children}
        </div>
    );
}

function Activity({ entries }: { entries: ActivityEntry[] }) {
    const t = useStrings();

    return entries.length === 0 ? (
        <Empty icon={<History className="size-4" />}>{t('record.overview.empty_activity')}</Empty>
    ) : (
        <div className={cn(cardLook, 'px-2 py-1.5')}>
            <Timeline entries={entries} isCompact />
        </div>
    );
}

function Related({ record, section, onTab }: { record: RecordPage['record']; section: RelatedSection; onTab: Props['onTab'] }) {
    const { label, count, items, empty, emptyIcon, viewAll, create, createLabel } = section;
    const end = (
        <>
            {viewAll && <ViewAll onClick={() => onTab(viewAll)} />}
            {create && (
                <Button variant="ghost" size="icon-sm" title={createLabel} aria-label={createLabel} className="text-muted-foreground max-sm:size-11" onClick={() => openForm({ entity: create, owner: record })}>
                    <Plus />
                </Button>
            )}
        </>
    );

    return (
        <Block heading={label} count={count} end={end} className={section.class}>
            {items.length > 0 ? (
                <ul className={cn(cardLook, 'px-2 py-1.5')}>
                    {items.map((item, index) => (
                        <li key={item.url ?? item.open?.record ?? index}>
                            <Item item={item} />
                        </li>
                    ))}
                </ul>
            ) : (
                empty && <Empty icon={emptyIcon && <PathIcon d={emptyIcon} className="size-4" />}>{empty}</Empty>
            )}
        </Block>
    );
}

const Avatar = ({ person }: { person: Person }) => person.image && <img src={person.image} alt={person.name} className="size-5 shrink-0 rounded-full object-cover" />;

const itemLook =
    'flex w-full items-center gap-2.5 rounded-md px-2 py-1.5 text-left text-sm outline-none hover:bg-(--surface-row-hover-bg) focus-visible:ring-2 focus-visible:ring-ring max-sm:min-h-16 tablet:min-h-11';

function Item({ item }: { item: RelatedItem }) {
    const { open } = item;
    const content = (
        <>
            {item.author ? <Avatar person={item.author} /> : <PathIcon d={item.icon} className="size-4 shrink-0 text-gray-400 dark:text-gray-500" />}
            <span className="flex min-w-0 flex-1 items-baseline gap-2 max-sm:flex-col max-sm:items-stretch max-sm:gap-0">
                <span className="max-w-full shrink-0 truncate font-medium max-sm:shrink max-sm:text-base/6">{item.title}</span>
                {item.snippet && <span className="min-w-0 truncate text-muted-foreground">{item.snippet}</span>}
            </span>
            {item.assignee && (
                <span className="flex max-w-40 shrink-0 items-center gap-1.5 text-gray-600 max-sm:hidden dark:text-gray-300">
                    <Avatar person={item.assignee} />
                    <span className="truncate">{item.assignee.name}</span>
                </span>
            )}
            {item.due && (
                <DueDate due={item.due}>
                    <Calendar className="size-3.5" />
                </DueDate>
            )}
            {item.time && <span className="shrink-0 text-muted-foreground tabular-nums">{item.time}</span>}
        </>
    );

    return item.url ? (
        <a href={item.url} className={itemLook}>
            {content}
        </a>
    ) : (
        <button type="button" tabIndex={0} className={itemLook} onClick={() => open && openForm(open)}>
            {content}
        </button>
    );
}
