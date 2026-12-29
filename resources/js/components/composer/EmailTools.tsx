import { FileText, Loader, Paperclip, Plus, Send, SquarePen, Trash2, Type } from 'lucide-react';
import { useId, useRef, useState, type ComponentProps } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuSeparator } from '@/components/ui/dropdown-menu';
import { Switch } from '@/components/ui/switch';
import type { EmailState, OpenEmail } from '../../lib/composer';
import { useStrings } from '../../lib/strings';
import { NewSignature } from './NewSignature';
import { NewTemplate } from './NewTemplate';
import { ToolbarMenu } from './ToolbarMenu';

const NO_SIGNATURE = '';

const look =
    'ei-composer-tool rounded-lg p-2 text-gray-400 transition outline-none hover:bg-gray-100 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-ring aria-expanded:bg-gray-100 aria-expanded:text-gray-700 dark:hover:bg-white/10 dark:hover:text-gray-200 dark:aria-expanded:bg-white/10 dark:aria-expanded:text-gray-200 [&>svg]:size-4';

export const ToolButton = ({ label, className, ...button }: ComponentProps<'button'> & { label: string }) => <button type="button" aria-label={label} title={label} className={cn(look, className)} {...button} />;

type Props = {
    state: EmailState;
    email: OpenEmail;
    canMassSend: boolean;
    isWaiting: boolean;
    isFormatting: boolean;
    onFormat: () => void;
    onDiscard: () => void;
};

export function EmailTools({ state, email, canMassSend, isWaiting, isFormatting, onFormat, onDiscard }: Props) {
    const t = useStrings();
    const id = useId();
    const picker = useRef<HTMLInputElement>(null);
    const [creating, setCreating] = useState<'signature' | 'template' | null>(null);
    const { draft, choices, client } = email;
    const isMassSend = canMassSend && draft.isMassSend;
    const signatures = choices.signatures.filter(({ mailboxId }) => mailboxId === draft.accountId);
    const action = (name: string) => t(`composer.actions.${name}`);

    return (
        <div
            className={cn(
                'ei-composer-tools flex shrink-0 flex-col gap-2 border-t border-gray-200 px-3 sm:px-5 dark:border-white/10 in-data-inline-composer:sticky in-data-inline-composer:bottom-0 in-data-inline-composer:z-10 in-data-inline-composer:bg-white dark:in-data-inline-composer:bg-gray-900',
                isMassSend ? 'py-3' : 'h-14 justify-center',
            )}
        >
            {isMassSend && (
                <p className="text-xs text-muted-foreground">
                    {t('composer.mass_send.outbox_hint')}{' '}
                    <a href={client.outboxUrl} className="font-medium text-primary-600 hover:underline dark:text-primary-400">
                        {t('composer.mass_send.view_outbox')}
                    </a>
                </p>
            )}
            <div className="flex items-center justify-between gap-3">
                <div className="flex items-center gap-1 max-sm:gap-0">
                    <ToolButton label={action('attach')} onClick={() => picker.current?.click()}>
                        <Paperclip />
                    </ToolButton>
                    <input
                        ref={picker}
                        type="file"
                        data-email-files=""
                        accept={client.files.accept}
                        multiple
                        hidden
                        onChange={(event) => {
                            state.attach([...(event.target.files ?? [])]);
                            event.target.value = '';
                        }}
                    />
                    <ToolbarMenu label={action('signature')} side="top" trigger={<button type="button" className={look} children={<SquarePen />} />}>
                        {signatures.length === 0 ? (
                            <Note>{t('composer.fields.signature_none')}</Note>
                        ) : (
                            <DropdownMenuRadioGroup value={draft.signatureId ?? NO_SIGNATURE}>
                                {[...signatures, { id: NO_SIGNATURE, name: t('composer.fields.signature_none') }].map(({ id, name }) => (
                                    <DropdownMenuRadioItem key={id} value={id} closeOnClick onClick={() => state.sign(id || null)}>
                                        <span className="truncate">{name}</span>
                                    </DropdownMenuRadioItem>
                                ))}
                            </DropdownMenuRadioGroup>
                        )}
                        <DropdownMenuSeparator />
                        <DropdownMenuItem onClick={() => setCreating('signature')}>
                            <Plus />
                            {action('create_signature')}
                        </DropdownMenuItem>
                    </ToolbarMenu>
                    <ToolbarMenu label={action('template')} side="top" trigger={<button type="button" className={look} children={<FileText />} />}>
                        {choices.templates.length === 0 && <Note>{t('composer.fields.template_none')}</Note>}
                        {choices.templates.map(({ id, name }) => (
                            <DropdownMenuItem key={id} onClick={() => void state.applyTemplate(id)}>
                                <span className="truncate">{name}</span>
                            </DropdownMenuItem>
                        ))}
                        <DropdownMenuSeparator />
                        <DropdownMenuItem onClick={() => setCreating('template')}>
                            <Plus />
                            {action('create_template')}
                        </DropdownMenuItem>
                    </ToolbarMenu>
                    <ToolButton label={action('formatting')} aria-pressed={isFormatting} className="ei-composer-formatting sm:hidden" onClick={onFormat}>
                        <Type />
                    </ToolButton>
                </div>
                <div className="flex items-center gap-3">
                    {canMassSend && (
                        <div className="flex items-center gap-3 max-sm:ms-auto">
                            <div className="flex items-center gap-1.5">
                                <Switch id={id} checked={isMassSend} className="max-sm:h-6! max-sm:w-11! max-sm:[&>span]:size-5! max-sm:[&>span]:data-checked:translate-x-5!" onCheckedChange={(checked) => void state.setMassSend(checked)} />
                                <label htmlFor={id} className="cursor-pointer text-xs text-gray-700 max-sm:py-3.5 dark:text-gray-200">
                                    {t('composer.mass_send.toggle')}
                                </label>
                            </div>
                            {isMassSend && draft.massRecipients.length > 0 && (
                                <ToolButton label={action('discard')} onClick={onDiscard}>
                                    <Trash2 />
                                </ToolButton>
                            )}
                        </div>
                    )}
                    <Button size="lg" disabled={state.isSending || isWaiting} focusableWhenDisabled className="ei-composer-send px-3" onClick={() => void state.send()}>
                        {state.isSending ? <Loader className="motion-safe:animate-spin" /> : <Send data-send-icon="" />}
                        {draft.isMassSend ? t('composer.mass_send.send_button', { count: draft.massRecipients.length }) : action('send')}
                    </Button>
                </div>
            </div>
            {creating === 'signature' && <NewSignature state={state} email={email} onClose={() => setCreating(null)} />}
            {creating === 'template' && <NewTemplate state={state} email={email} onClose={() => setCreating(null)} />}
        </div>
    );
}

const Note = ({ children }: { children: string }) => <p className="px-2 py-1.5 text-xs text-muted-foreground italic">{children}</p>;
