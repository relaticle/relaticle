import { CircleCheck, CircleX, Copy, SquarePen, Trash } from 'lucide-react';
import { lazy, Suspense, useState } from 'react';
import { Button } from '@/components/ui/button';
import { ask } from '../../../lib/ask';
import { useStrings } from '../../../lib/strings';
import { tellFailure } from '../../../lib/toast';
import { ListTable, Subject } from './ListTable';
import { ListTools, NewTemplateButton } from './ListTools';
import { NoRows } from './NoRows';
import type { TemplateRow } from './types';
import type { EmailLists } from './useEmailLists';

const loadSheet = async () => await import('./TemplateSheet');
const TemplateSheet = lazy(loadSheet);

const NONE = '—';

export function TemplateList({ lists }: { lists: EmailLists }) {
    const t = useStrings();
    // A new template has no id, and the sheet stays drawn while it slides away.
    const [opened, setOpened] = useState<{ id: string | null; isOpen: boolean } | null>(null);
    const open = async (id: string | null) => {
        try {
            await loadSheet();
            setOpened({ id, isOpen: true });
        } catch {
            tellFailure();
        }
    };
    const create = () => void open(null);
    const list = lists.list.data as TemplateRow[];
    const hasTools = list.some(({ can }) => can.update || can.delete);

    const askToDelete = ({ id, name }: TemplateRow) =>
        ask({
            title: t('ui.delete_title', { label: name }),
            submit: t('ui.delete'),
            tone: 'danger',
            run: () => lists.change([id], 'composer/templates', { method: 'DELETE', body: { ids: [id] } }),
        });

    return (
        <>
            <ListTools lists={lists} button={<NewTemplateButton onClick={create} />} />
            <ListTable<TemplateRow>
                lists={lists}
                label={t('emails.tabs.templates')}
                nameOf={({ name }) => name}
                columns={[
                    { name: 'name', label: t('ui.name'), isSortable: true, cell: ({ name }) => name },
                    { name: 'subject', label: t('template.fields.subject.label'), className: 'w-1/2', cell: ({ subject }) => <Subject>{subject}</Subject> },
                    { name: 'is_shared', label: t('template.columns.is_shared.label'), cell: ({ isShared }) => <Shared isShared={isShared} /> },
                    { name: 'creator', label: t('template.columns.creator.label'), cell: ({ creator }) => creator ?? <span className="text-muted-foreground">{NONE}</span> },
                    { name: 'created_at', label: t('template.columns.created_at.label'), isSortable: true, cell: ({ created }) => created.text },
                ]}
                tools={hasTools ? (row) => (row.can.update || row.can.delete) && <Tools row={row} onEdit={() => void open(row.id)} onDelete={() => askToDelete(row)} /> : undefined}
                phone={({ subject, creator, created }) => ({ lines: [subject, creator ?? ''].filter(Boolean), date: created.phone })}
                empty={
                    <NoRows lists={lists} icon={<Copy className="size-5" />} heading={t('template.empty.heading')} text={t('template.empty.description')}>
                        <NewTemplateButton onClick={create} />
                    </NoRows>
                }
            />
            {opened && (
                <Suspense>
                    <TemplateSheet key={opened.id} id={opened.id} isOpen={opened.isOpen} lists={lists} onClose={() => setOpened({ ...opened, isOpen: false })} />
                </Suspense>
            )}
        </>
    );
}

function Shared({ isShared }: { isShared: boolean }) {
    const t = useStrings();
    const Icon = isShared ? CircleCheck : CircleX;
    const label = t(isShared ? 'ui.yes' : 'ui.no');

    return (
        <span role="img" aria-label={label} title={label} className={isShared ? 'text-success-600 dark:text-success-400' : 'text-danger-600 dark:text-danger-400'}>
            <Icon className="size-6" />
        </span>
    );
}

function Tools({ row: { can }, onEdit, onDelete }: { row: TemplateRow; onEdit: () => void; onDelete: () => void }) {
    const t = useStrings();
    const look = 'max-sm:size-11 max-lg:pointer-coarse:size-11';

    return (
        <span className="flex justify-end">
            {can.update && (
                <Button variant="ghost" size="icon-sm" aria-label={t('template.actions.edit.label')} title={t('template.actions.edit.label')} className={`text-primary-600 hover:text-primary-600 dark:text-primary-400 ${look}`} onClick={onEdit}>
                    <SquarePen className="size-4 max-sm:size-5" />
                </Button>
            )}
            {can.delete && (
                <Button variant="ghost" size="icon-sm" aria-label={t('template.actions.delete.label')} title={t('template.actions.delete.label')} className={`text-danger-600 hover:text-danger-600 dark:text-danger-400 ${look}`} onClick={onDelete}>
                    <Trash className="size-4 max-sm:size-5" />
                </Button>
            )}
        </span>
    );
}
