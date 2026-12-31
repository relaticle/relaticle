import { EllipsisVertical, SquarePen, Trash } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { ask } from '../../../lib/ask';
import { openComposer } from '../../../lib/composer';
import { useFrame } from '../../../lib/frame';
import { translator, useStrings } from '../../../lib/strings';
import { SheetBar } from '../../SheetBar';
import { ListTable, Subject } from './ListTable';
import { ComposeButton, ListTools } from './ListTools';
import { NoRows } from './NoRows';
import type { DraftRow } from './types';
import type { EmailLists } from './useEmailLists';

const open = ({ id }: DraftRow) => openComposer({ draftId: id });

export function DraftList({ lists }: { lists: EmailLists }) {
    const t = useStrings();
    const { strings } = useFrame();
    const to = translator(strings)('composer.fields.to');

    return (
        <>
            <ListTools lists={lists} button={<ComposeButton />} />
            <ListTable<DraftRow>
                lists={lists}
                label={t('emails.tabs.drafts')}
                nameOf={({ subject }) => subject}
                onOpen={open}
                columns={[
                    {
                        name: 'subject',
                        label: t('emails.drafts.columns.subject'),
                        className: 'w-full max-w-0',
                        cell: ({ subject, text }) => (
                            <>
                                <span className="block truncate leading-6">
                                    <Subject>{subject}</Subject>
                                </span>
                                {text && <span className="mt-0.5 block truncate leading-6 text-muted-foreground">{text}</span>}
                            </>
                        ),
                    },
                    {
                        name: 'updated_at',
                        label: t('emails.drafts.columns.last_edited'),
                        isSortable: true,
                        cell: ({ edited }) => (
                            <span title={edited.full} className="block text-right text-muted-foreground">
                                {edited.text}
                            </span>
                        ),
                    },
                ]}
                tools={(draft) => <DraftMenu draft={draft} lists={lists} />}
                phone={({ to: names, text, edited }) => ({ lines: [names && `${to}: ${names}`, text].filter(Boolean), date: edited.phone })}
                empty={
                    <NoRows lists={lists} icon={<SquarePen className="size-5" />} heading={t('emails.drafts.empty.heading')} text={t('emails.drafts.empty.description')}>
                        <ComposeButton />
                    </NoRows>
                }
            />
        </>
    );
}

function DraftMenu({ draft, lists }: { draft: DraftRow; lists: EmailLists }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const label = t('ui.actions');

    const askToDelete = () =>
        ask({
            title: t('emails.drafts.actions.delete'),
            submit: t('ui.delete'),
            tone: 'danger',
            run: () => lists.change([draft.id], 'email-drafts', { method: 'DELETE', body: { ids: [draft.id] } }),
        });

    return (
        <DropdownMenu open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger render={<Button variant="ghost" size="icon" aria-label={label} title={label} className="text-muted-foreground max-sm:size-11 max-lg:pointer-coarse:size-11" />}>
                <EllipsisVertical className="size-5" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" aria-label={label} heading={<SheetBar title={label} onClose={() => setIsOpen(false)} />}>
                <DropdownMenuItem onClick={() => open(draft)}>
                    <SquarePen />
                    {t('emails.drafts.actions.open')}
                </DropdownMenuItem>
                <DropdownMenuItem variant="destructive" onClick={askToDelete}>
                    <Trash />
                    {t('emails.drafts.actions.delete')}
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
