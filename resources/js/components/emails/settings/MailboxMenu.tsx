import { EllipsisVertical, RefreshCw, Star, Trash } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { ask } from '../../../lib/ask';
import { useStrings } from '../../../lib/strings';
import { tellFailure } from '../../../lib/toast';
import type { Mailbox } from './types';
import { useSave } from './useSave';
import { IconMenu } from '../../IconMenu';

type Props = { mailbox: Mailbox; only: string[]; className?: string; onDisconnected?: () => void };

export function MailboxMenu({ mailbox: { id, email, isDefault, urls }, only, className, onDisconnected }: Props) {
    const t = useStrings();
    const text = (key: string) => t(`mailboxes.actions.${key}`);
    const { send, save } = useSave(only);
    const path = `mailboxes/${id}`;
    const label = `${text('manage')}: ${email}`;

    const disconnect = async () => {
        if (onDisconnected) {
            await send(path, { method: 'DELETE' });
            onDisconnected();
        } else {
            await save(path, { method: 'DELETE' });
        }
    };

    return (
        <IconMenu
            label={label}
            heading={email}
            align="end"
            trigger={
                <Button variant="ghost" size="icon" tabIndex={0} className={className}>
                    <EllipsisVertical className="size-5" />
                </Button>
            }
        >
            {!isDefault && (
                <DropdownMenuItem onClick={() => void save(`${path}/default`, { method: 'PUT' }).catch(tellFailure)}>
                    <Star />
                    {text('set_default')}
                </DropdownMenuItem>
            )}
            {/* The provider asks for access on a page of its own. */}
            <DropdownMenuItem render={<a href={urls.reconnect} target="_blank" rel="noreferrer" />}>
                <RefreshCw />
                {text('reconnect')}
            </DropdownMenuItem>
            <DropdownMenuItem variant="destructive" onClick={() => ask({ title: text('disconnect'), body: `${email}\n${t('ui.are_you_sure')}`, submit: t('ui.confirm'), tone: 'danger', run: disconnect })}>
                <Trash />
                {text('disconnect')}
            </DropdownMenuItem>
        </IconMenu>
    );
}
