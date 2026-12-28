import { Calendar, Check, History, Plus } from 'lucide-react';
import { useState, type CSSProperties, type ReactNode } from 'react';
import { openForm } from '../../lib/record-form';
import { completeTask } from '../../lib/related';
import { useStrings } from '../../lib/strings';
import { tellFailure } from '../../lib/toast';
import { PathIcon } from '../PathIcon';
import { IconButton } from '../ui';
import { DetailEntry, Entry } from './Entry';
import { Section, Skeleton, Stack } from './layout';
import type { CompanyPage, Detail, Due, NextTask, Person, RelatedItem, RelatedSection } from './types';

const NEXT_TASK = 'next_task';
const ACTIVITY_TAB = '0';

const cards = { '--cols-default': 'repeat(1, minmax(0, 1fr))', '--cols-sm': 'repeat(2, minmax(0, 1fr))', '--cols-xl': 'repeat(3, minmax(0, 1fr))' } as CSSProperties;
const card = { '--col-span-default': 'span 1 / span 1' } as CSSProperties;

const openTask = (id: string) => openForm({ entity: 'task', record: id });

type Props = { page: CompanyPage; onTab: (key: string) => void; onAllDetails: (opener: HTMLElement) => void };

export function Overview({ page, onTab, onAllDetails }: Props) {
    const { nextTask, activity, related, hasEmail } = page;
    const t = useStrings();

    return (
        <Stack>
            <div className="fi-record-overview">
                <Stack>
                    {nextTask && <PhoneNextTask key={nextTask.id} task={nextTask} company={page.company.url} />}
                    <Highlights page={page} onAllDetails={onAllDetails} />
                    <Section
                        isFixed
                        className="fi-record-overview-section"
                        heading={t('record.overview.activity')}
                        end={
                            <button type="button" className="fi-link fi-size-sm" onClick={() => onTab(ACTIVITY_TAB)}>
                                <span className="fi-link-label">{t('record.overview.view_all')}</span>
                            </button>
                        }
                    >
                        {activity ? <Activity entries={activity} /> : <Skeleton rows={3} inCard />}
                    </Section>
                    <div className="fi-record-overview-related">
                        {related
                            ? related.map((section) => <Related key={section.label} company={page.company.id} section={section} onTab={onTab} />)
                            : ['notes', 'tasks', ...(hasEmail ? ['emails'] : []), 'opportunities'].map((name) => (
                                  <section key={name} className={`fi-record-overview-section ${name === 'opportunities' ? 'sm:hidden' : 'max-sm:hidden'}`}>
                                      <RelatedHeader label={t(`record.overview.${name}`)} />
                                      <Skeleton rows={2} inCard />
                                  </section>
                              ))}
                    </div>
                </Stack>
            </div>
        </Stack>
    );
}

function DueDate({ due, children }: { due: Due; children?: ReactNode }) {
    return (
        <span className={`fi-record-due fi-record-due-${due.tone}`}>
            {children}
            {due.label}
        </span>
    );
}

function PhoneNextTask({ task, company }: { task: NextTask; company: string }) {
    const t = useStrings();
    const [isDone, setIsDone] = useState(false);

    const complete = () => {
        setIsDone(true);
        completeTask(company, task.id, t).catch(() => {
            setIsDone(false);
            tellFailure();
        });
    };

    return (
        <section className="fi-phone-next-task">
            <h3 className="fi-phone-next-task-title">{t('record.phone.next_task')}</h3>
            <div className={`fi-record-overview-card ${isDone ? 'opacity-50' : ''}`}>
                {task.canTick && (
                    <button type="button" role="checkbox" aria-checked={isDone} disabled={isDone} aria-label={t('record.phone.complete', { name: task.title })} className="fi-phone-tick" onClick={complete}>
                        <span>
                            <Check className="fi-icon fi-size-md" />
                        </span>
                    </button>
                )}
                <button type="button" className="fi-phone-next-task-open" onClick={() => openTask(task.id)}>
                    <span className="min-w-0 flex-1">
                        <span className="line-clamp-2 text-base/6 font-medium text-gray-950 dark:text-white">{task.title}</span>
                        {task.assignee && <span className="block truncate text-sm/5 text-gray-500 dark:text-gray-400">{task.assignee}</span>}
                    </span>
                    {task.due && <DueDate due={task.due} />}
                </button>
            </div>
        </section>
    );
}

function Highlights({ page, onAllDetails }: Pick<Props, 'page' | 'onAllDetails'>) {
    const t = useStrings();
    const { highlights, details, nextTask, can } = page;
    const shown = highlights.map((highlight) => (typeof highlight === 'string' ? details.fields.find((detail) => detail.name === highlight) : highlight)).filter((detail) => detail !== undefined);

    return (
        <Section
            isFixed
            className="fi-record-overview-section fi-record-highlights"
            heading={
                <>
                    <span className="max-sm:hidden">{t('record.overview.highlights')}</span>
                    <span className="sm:hidden">{t('record.sections.details')}</span>
                </>
            }
        >
            <div>
                <div className="fi-grid sm:fi-grid-cols xl:fi-grid-cols fi-sc fi-sc-has-gap" style={cards}>
                    {shown.map((detail) => (
                        <div key={detail.name} className="fi-grid-col" style={card}>
                            <div className="fi-sc-component">
                                {detail.name === NEXT_TASK ? (
                                    <NextTaskCard detail={detail} task={nextTask} />
                                ) : (
                                    <DetailEntry detail={detail} palettes={details.palettes} placeholder={detail.name === 'last_interaction_at' ? t('record.overview.no_interaction') : undefined} isHighlight />
                                )}
                            </div>
                        </div>
                    ))}
                </div>
            </div>
            <button type="button" className="fi-phone-details-link" aria-haspopup="dialog" onClick={(event) => onAllDetails(event.currentTarget)}>
                {t(can.update ? 'record.phone.all_details' : 'record.phone.read_details')}
            </button>
        </Section>
    );
}

function NextTaskCard({ detail, task }: { detail: Detail; task: NextTask | null }) {
    const t = useStrings();

    return (
        <Entry label={detail.label} icon={detail.icon} isHighlight>
            {task ? (
                <button type="button" className="fi-record-next-task" onClick={() => openTask(task.id)}>
                    <span className="fi-record-next-task-title">{task.title}</span>
                    {task.due && <DueDate due={task.due} />}
                </button>
            ) : (
                <span className="fi-record-highlight-empty" data-next-task>
                    {t('record.overview.no_next_task')}
                </span>
            )}
        </Entry>
    );
}

function Empty({ icon, children }: { icon: ReactNode; children: ReactNode }) {
    return (
        <div className="fi-record-overview-empty">
            <span className="fi-record-overview-empty-icon">{icon}</span>
            {children}
        </div>
    );
}

// The server draws an entry, because the Activity tab of every record shows it the same way.
function Activity({ entries }: { entries: { id: string; html: string }[] }) {
    const t = useStrings();

    if (entries.length === 0) {
        return <Empty icon={<History className="fi-icon fi-size-md" />}>{t('record.overview.empty_activity')}</Empty>;
    }

    return (
        <div className="fi-record-overview-card fi-record-overview-activity">
            <ol className="flex flex-col">
                {entries.map((entry, index) => (
                    <li key={entry.id} className="relative">
                        {index < entries.length - 1 && (
                            <span aria-hidden="true" className="absolute top-9 -bottom-2 left-2 flex w-7 justify-center">
                                <span className="w-px bg-gray-200 dark:bg-white/10" />
                            </span>
                        )}
                        <div dangerouslySetInnerHTML={{ __html: entry.html }} />
                    </li>
                ))}
            </ol>
        </div>
    );
}

function RelatedHeader({ label, count, children }: { label: string; count?: string; children?: ReactNode }) {
    return (
        <header className="fi-record-overview-related-header">
            <h3 className="fi-record-overview-related-title">
                {label} {count !== undefined && <span className="fi-record-overview-count">{count}</span>}
            </h3>
            <div className="fi-record-overview-related-actions">{children}</div>
        </header>
    );
}

function Related({ company, section, onTab }: { company: string; section: RelatedSection; onTab: Props['onTab'] }) {
    const t = useStrings();
    const { viewAll, create } = section;

    return (
        <section className={`fi-record-overview-section ${section.class}`}>
            <RelatedHeader label={section.label} count={section.count}>
                {viewAll && (
                    <button type="button" className="fi-record-overview-view-all" onClick={() => onTab(viewAll)}>
                        {t('record.overview.view_all')}
                    </button>
                )}
                {create && <IconButton icon={Plus} label={section.createLabel ?? ''} className="fi-record-overview-add" onClick={() => openForm({ entity: create, company })} />}
            </RelatedHeader>
            {section.items.length > 0 ? (
                <ul className="fi-record-overview-card fi-record-overview-list">
                    {section.items.map((item, index) => (
                        <li key={item.url ?? item.open?.record ?? index}>
                            <Item item={item} />
                        </li>
                    ))}
                </ul>
            ) : (
                section.empty && <Empty icon={section.emptyIcon && <PathIcon d={section.emptyIcon} className="lucide fi-icon fi-size-md" />}>{section.empty}</Empty>
            )}
        </section>
    );
}

const Avatar = ({ person, className = '' }: { person: Person; className?: string }) => person.image && <img src={person.image} alt={person.name} className={`fi-avatar fi-circular xs ${className}`} />;

function Item({ item }: { item: RelatedItem }) {
    const { open } = item;
    const content = (
        <>
            {item.author ? <Avatar person={item.author} className="fi-record-overview-item-avatar" /> : <PathIcon d={item.icon} className="lucide fi-icon fi-size-md fi-record-overview-item-icon" />}
            <span className="fi-record-overview-item-text">
                <span className="fi-record-overview-item-title">{item.title}</span>
                {item.snippet && <span className="fi-record-overview-item-snippet">{item.snippet}</span>}
            </span>
            {item.assignee && (
                <span className="fi-record-overview-item-person">
                    <Avatar person={item.assignee} />
                    <span className="truncate">{item.assignee.name}</span>
                </span>
            )}
            {item.due && (
                <DueDate due={item.due}>
                    <Calendar className="fi-icon fi-size-md size-3.5" />
                </DueDate>
            )}
            {item.time && <span className="fi-record-overview-item-meta">{item.time}</span>}
        </>
    );

    return item.url ? (
        <a href={item.url} className="fi-record-overview-item">
            {content}
        </a>
    ) : (
        <button type="button" className="fi-record-overview-item" onClick={() => open && openForm(open)}>
            {content}
        </button>
    );
}
