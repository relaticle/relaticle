import { router } from '@inertiajs/react';
import { cn } from 'cn';
import { Check, ClipboardCheck, Plus } from 'lucide-react';
import { useState, type MouseEvent } from 'react';
import { Button } from '@/components/ui/button';
import { useFormInAddress } from '../../lib/form-address';
import { openForm } from '../../lib/record-form';
import { completeTask, RELATED_CHANGED, tellRelatedChanged } from '../../lib/related';
import { useStrings } from '../../lib/strings';
import { tellFailure } from '../../lib/toast';
import { useWindowEvent } from '../../lib/window-event';
import { RecordForm } from '../form/RecordForm';
import { FrameLink } from '../frame/FrameLink';
import { block, Placeholder, quietLink, Section } from './Section';
import type { HomePage, MyTask } from './types';

const FADE = 450;

export function MyTasks({ tasks: { items, canTick, canUpdate, canCreate }, urls }: Pick<HomePage, 'tasks' | 'urls'>) {
    const t = useStrings();
    const forgetForm = useFormInAddress('task', canUpdate);
    const create = () => openForm({ entity: 'task' });

    useWindowEvent(RELATED_CHANGED, () => router.reload({ only: ['tasks'] }));

    return (
        <Section
            icon={ClipboardCheck}
            heading={t('home.tasks.heading')}
            count={items.length}
            className="mt-14 max-sm:mt-4"
            tools={
                <div className="flex items-center gap-2 max-sm:-mr-3 max-sm:gap-0 tablet:-mr-3">
                    <FrameLink href={urls.myTasks} className={cn(quietLink, 'touch-target relative max-sm:flex max-sm:items-center max-sm:px-3')}>
                        {t('home.tasks.view_all')}
                    </FrameLink>
                    {canCreate && items.length > 0 && (
                        <Button variant="ghost" size="icon-xs" tabIndex={0} aria-label={t('home.tasks.create_action_label')} title={t('home.tasks.create_action_label')} className="text-gray-500 max-sm:size-11 tablet:size-11 dark:text-gray-400 [&_svg]:size-5!" onClick={create}>
                            <Plus />
                        </Button>
                    )}
                </div>
            }
        >
            {items.length === 0 ? (
                <Placeholder title={t('home.tasks.empty.title')} text={t('home.tasks.empty.description')}>
                    {canCreate && (
                        <Button variant="outline" tabIndex={0} className="mt-4 h-8.5 max-sm:h-11" onClick={create}>
                            <Plus className="text-gray-400 dark:text-gray-500" />
                            {t('home.tasks.create_action_label')}
                        </Button>
                    )}
                </Placeholder>
            ) : (
                <ul className={cn(block, 'divide-y divide-(--border-subtle)')}>
                    {items.map((task) => (
                        <Row key={task.id} task={task} tickUrl={canTick ? `${urls.tasks}/table/${task.id}/tick` : null} opensForm={canUpdate} />
                    ))}
                </ul>
            )}
            <RecordForm url={urls.tasks} onSaved={tellRelatedChanged} onClose={forgetForm} />
        </Section>
    );
}

// A ticked task folds away before it is saved. A task that is not saved comes back.
function Row({ task: { id, title, company, url, due }, tickUrl, opensForm }: { task: MyTask; tickUrl: string | null; opensForm: boolean }) {
    const t = useStrings();
    const [isTicked, setIsTicked] = useState(false);

    const tick = (address: string) => {
        setIsTicked(true);
        setTimeout(
            () =>
                completeTask(address, t).catch(() => {
                    setIsTicked(false);
                    tellFailure();
                }),
            FADE,
        );
    };

    const open = (event: MouseEvent) => {
        if (opensForm && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            openForm({ entity: 'task', record: id });
        }
    };

    return (
        <li className={cn('grid transition-all delay-150 duration-300 ease-out motion-reduce:transition-none', isTicked ? 'grid-rows-[0fr] opacity-0' : 'grid-rows-[1fr]')}>
            <div className="flex items-center gap-3 overflow-hidden pl-4 transition hover:bg-(--surface-row-hover-bg) max-sm:min-h-13">
                {tickUrl && (
                    <button
                        type="button"
                        role="checkbox"
                        aria-checked={isTicked}
                        aria-label={`${t('home.tasks.complete')}: ${title}`}
                        title={t('home.tasks.complete')}
                        disabled={isTicked}
                        className={cn(
                            'relative flex size-4 shrink-0 items-center justify-center rounded-full border outline-none transition duration-200 after:absolute after:-inset-2 tablet:size-5 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 max-sm:size-6 max-sm:after:-inset-2.5',
                            isTicked ? 'border-primary-600 bg-primary-600 dark:border-primary-500 dark:bg-primary-500' : 'border-gray-400 hover:border-primary-500 dark:border-gray-500 dark:hover:border-primary-400',
                        )}
                        onClick={() => tick(tickUrl)}
                    >
                        <Check className={cn('size-3 text-white transition duration-200 motion-reduce:transition-none', isTicked ? 'scale-100' : 'scale-50 opacity-0')} />
                    </button>
                )}
                <FrameLink href={url} className="flex min-w-0 flex-1 items-center gap-3 py-3 pr-4 outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset max-sm:py-2" onClick={open}>
                    <span className="min-w-0 flex-1">
                        <span title={title} className={cn('block truncate text-sm transition duration-200 max-sm:text-base/6', isTicked ? 'text-gray-400 line-through dark:text-gray-500' : 'text-gray-900 dark:text-white')}>
                            {title}
                        </span>
                        {company && <span className="block truncate text-sm text-gray-500 sm:hidden dark:text-gray-400">{company}</span>}
                    </span>
                    {due && (
                        <time dateTime={due.date} title={due.full} className={cn('shrink-0 text-xs whitespace-nowrap tabular-nums max-sm:text-sm', due.isPressing ? 'text-red-600 dark:text-red-400' : 'text-gray-500 dark:text-gray-400')}>
                            {due.text}
                        </time>
                    )}
                </FrameLink>
            </div>
        </li>
    );
}
