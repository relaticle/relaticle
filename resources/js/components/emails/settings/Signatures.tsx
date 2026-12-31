import { cn } from 'cn';
import { Plus, SquarePen, Trash } from 'lucide-react';
import { Suspense, useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { ask } from '../../../lib/ask';
import { part } from '../../../lib/part';
import { useStrings } from '../../../lib/strings';
import { tellFailure } from '../../../lib/toast';
import { SectionButton } from '../../settings/Section';
import { ToneBadge } from '../../ToneBadge';
import type { MailboxChoice } from './SignatureDialog';
import type { Signature } from './types';
import { useSave } from './useSave';

// The text editor in it is large.
const SignatureDialog = part(() => import('./SignatureDialog'));

const ONLY = ['signatures'];

type Opened = { signature: Signature | null };
type Props = {
    signatures: Signature[];
    // The mailbox a new signature belongs to, or those the member can choose from.
    mailbox: string | MailboxChoice[];
    create: string;
    // The page of all signatures names the mailbox of each, and its buttons say what they do.
    isLabelled?: boolean;
    children: (add: ReactNode, cards: ReactNode) => ReactNode;
};

// The signatures and what can be done with them. The page puts the button and the cards where they belong.
export function Signatures({ signatures, mailbox, create, isLabelled = false, children }: Props) {
    const t = useStrings();
    const [opened, setOpened] = useState<Opened | null>(null);
    const { save } = useSave(ONLY);
    const open = async (signature: Signature | null) => {
        try {
            await SignatureDialog.read();
            setOpened({ signature });
        } catch {
            tellFailure();
        }
    };

    const askToDelete = ({ id, name }: Signature) =>
        ask({ title: t('ui.delete'), body: `${name}\n${t('ui.are_you_sure')}`, submit: t('ui.confirm'), tone: 'danger', run: () => save(`signatures/${id}`, { method: 'DELETE' }) });

    return (
        <>
            {children(
                <Button className="max-sm:h-11" onClick={() => void open(null)}>
                    <Plus />
                    {create}
                </Button>,
                <ul className="flex flex-col gap-3">
                    {signatures.map((signature) => (
                        <li key={signature.id}>
                            <Card signature={signature} isLabelled={isLabelled} onEdit={() => void open(signature)} onDelete={() => askToDelete(signature)} />
                        </li>
                    ))}
                </ul>,
            )}
            {opened && (
                <Suspense>
                    <SignatureDialog heading={opened.signature ? t('signature.actions.edit') : create} signature={opened.signature} mailbox={mailbox} only={ONLY} onClose={() => setOpened(null)} />
                </Suspense>
            )}
        </>
    );
}

type CardProps = { signature: Signature; isLabelled: boolean; onEdit: () => void; onDelete: () => void };

function Card({ signature: { name, html, isDefault, mailbox }, isLabelled, onEdit, onDelete }: CardProps) {
    const t = useStrings();
    const edit = { 'aria-label': `${t('signature.actions.edit')}: ${name}`, title: isLabelled ? undefined : t('signature.actions.edit'), tabIndex: 0, onClick: onEdit };
    const remove = { 'aria-label': t('form.delete', { value: name }), title: isLabelled ? undefined : t('ui.delete'), tabIndex: 0, onClick: onDelete };

    return (
        <article aria-label={name} className="grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 rounded-xl border border-gray-200 p-4 dark:border-white/10">
            <header className={cn('flex flex-col gap-0.5', isLabelled && 'max-sm:col-span-2')}>
                <div className="flex flex-wrap items-center gap-2">
                    <h3 className="min-w-0 text-sm font-medium wrap-anywhere text-gray-950 dark:text-white">{name}</h3>
                    {isDefault && <ToneBadge tone="success">{t('signature.default_badge')}</ToneBadge>}
                </div>
                {isLabelled && <p className="text-xs wrap-anywhere text-muted-foreground">{mailbox}</p>}
            </header>
            {isLabelled ? (
                <div className="flex gap-2 max-sm:col-span-2 max-sm:row-start-3 max-sm:mt-3 sm:row-span-2">
                    <Button {...edit} variant="outline" className="max-sm:h-11">
                        <SquarePen />
                        {t('signature.actions.edit')}
                    </Button>
                    <SectionButton {...remove} isDanger isSmall>
                        <Trash />
                        {t('ui.delete')}
                    </SectionButton>
                </div>
            ) : (
                <div className="-my-1.5 -mr-1.5 flex max-sm:-my-2.5 max-sm:-mr-2.5">
                    <Button {...edit} variant="ghost" size="icon" className="text-muted-foreground max-sm:size-11">
                        <SquarePen className="size-5" />
                    </Button>
                    <Button {...remove} variant="ghost" size="icon" className="text-danger-600 max-sm:size-11 dark:text-danger-400">
                        <Trash className="size-5" />
                    </Button>
                </div>
            )}
            <div
                className={cn('prose prose-sm mt-3 max-w-none rounded-lg bg-gray-50 px-3 py-2 text-sm wrap-anywhere dark:bg-white/5 dark:prose-invert', isLabelled ? 'max-sm:col-span-2' : 'col-span-2')}
                dangerouslySetInnerHTML={{ __html: html }}
            />
        </article>
    );
}
