import { ChevronLeft, Plus, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { EmailState, OpenEmail } from '../../lib/composer';
import { useCounted, useStrings } from '../../lib/strings';
import { AddresseeField, Avatar } from './AddresseeField';
import { ToolButton } from './EmailTools';

export function MassRecipients({ state: { addAddressee, change }, email: { draft, client }, onBack }: { state: EmailState; email: OpenEmail; onBack: () => void }) {
    const t = useStrings();
    const counted = useCounted();
    const recipients = draft.massRecipients;
    const add = t('composer.mass_send.add_recipients');

    return (
        <aside className="ei-composer-recipients flex w-72 shrink-0 flex-col border-l border-gray-200 bg-gray-50 max-md:min-h-48 max-md:w-full max-md:flex-1 max-md:border-t max-md:border-l-0 dark:border-white/10 dark:bg-white/5">
            <div className="flex h-14 shrink-0 items-center gap-1 pe-4 sm:hidden">
                <Button variant="ghost" aria-label={t('composer.back')} className="size-11 text-gray-600 dark:text-gray-300" onClick={onBack}>
                    <ChevronLeft className="size-5.5" />
                </Button>
                <p className="min-w-0 truncate text-base font-semibold">{recipients.length === 0 ? add : counted('composer.counts.recipients', recipients.length)}</p>
            </div>
            <div className="border-b border-gray-200 p-3 dark:border-white/10">
                <div className="flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 transition focus-within:border-primary-500 focus-within:ring-1 focus-within:ring-primary-500 max-sm:min-h-12 dark:border-white/10 dark:bg-gray-900 dark:focus-within:border-primary-500">
                    <Plus className="size-4 shrink-0 text-gray-400" />
                    <AddresseeField
                        label={add}
                        placeholder={add}
                        addressees={client.people}
                        isTaken={({ type, id }) => type === 'person' && recipients.some(({ personId }) => personId === id)}
                        className="flex-1 max-sm:text-base"
                        hasBox
                        onPick={(addressee) => void addAddressee(addressee)}
                    />
                </div>
            </div>
            <ul className="min-h-0 flex-1 divide-y divide-gray-100 overflow-y-auto dark:divide-white/5">
                {recipients.length === 0 && <li className="px-3 py-6 text-center text-xs text-gray-500 dark:text-gray-400">{add}</li>}
                {recipients.map(({ personId, name, email }) => (
                    <li key={personId} className="flex items-center gap-3 px-3 py-2.5">
                        <Avatar of={{ avatarUrl: null, iconPath: client.personIcon, circular: true }} className="size-8" />
                        <div title={name === email ? email : `${name} · ${email}`} className="min-w-0 flex-1">
                            <p className="truncate text-sm font-medium">{name}</p>
                            <p className="truncate text-xs text-muted-foreground">{email}</p>
                        </div>
                        <ToolButton label={`${t('composer.actions.remove_recipient')}: ${name}`} className="p-1" onClick={() => change({ massRecipients: recipients.filter((other) => other.personId !== personId) })}>
                            <X />
                        </ToolButton>
                    </li>
                ))}
            </ul>
        </aside>
    );
}
