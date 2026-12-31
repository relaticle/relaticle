import { ChevronRight } from 'lucide-react';
import { Fragment, useState, type ReactNode } from 'react';
import { cn } from 'cn';
import type { EmailState, OpenEmail } from '../../lib/composer';
import { useCounted, useStrings } from '../../lib/strings';
import { Recipients, useAddressees } from './Recipients';

const row = 'flex min-h-10 items-start gap-3';
const name = 'flex h-10 w-14 shrink-0 items-center text-xs font-medium tracking-wide whitespace-nowrap text-gray-500 dark:text-gray-400 uppercase';

type Props = { state: EmailState; email: OpenEmail; className?: string; onPickRecipients: () => void };

export function EmailFields({ state: { change, pickMailbox }, email: { draft, choices, client, errors }, className, onPickRecipients }: Props) {
    const t = useStrings();
    const counted = useCounted();
    const addressees = useAddressees(client);
    const [copies, setCopies] = useState({ cc: draft.cc.length > 0, bcc: draft.bcc.length > 0 });
    const mailbox = choices.mailboxes.find(({ id }) => id === draft.accountId);
    const { isMassSend, massRecipients } = draft;

    if (isMassSend && (copies.cc || copies.bcc)) {
        setCopies({ cc: false, bcc: false });
    }

    const label = (field: string) => t(`composer.fields.${field}`);
    const errorOf = (field: string) => errors[field] ?? Object.entries(errors).find(([key]) => key.startsWith(`${field}.`))?.[1];

    const recipients = (field: 'to' | 'cc' | 'bcc') => <Recipients label={label(field)} value={draft[field]} addressees={addressees} onChange={(value) => change({ [field]: value })} />;

    return (
        <div className={cn('ei-composer-fields shrink-0 divide-y divide-gray-100 text-sm dark:divide-white/5', className)}>
            <div className={`${row} ei-composer-from`}>
                <span className={name}>{label('from')}</span>
                <span className="flex h-10 min-w-0 flex-1 items-center gap-2">
                    {mailbox && <img src={mailbox.image} alt="" className="size-6 shrink-0 rounded-full object-cover" />}
                    {choices.mailboxes.length > 1 ? (
                        <select
                            aria-label={label('from')}
                            value={draft.accountId ?? ''}
                            className="-ms-1.5 tablet:min-h-11 field-sizing-content w-fit max-w-full cursor-pointer truncate rounded-md border-0 bg-transparent ps-1.5 pe-5 text-sm text-foreground outline-none hover:bg-gray-100 focus-visible:bg-gray-100 dark:hover:bg-white/10 dark:focus-visible:bg-white/10"
                            onChange={(event) => {
                                const picked = choices.mailboxes.find(({ id }) => id === event.target.value);

                                if (picked) {
                                    pickMailbox(picked);
                                }
                            }}
                        >
                            {choices.mailboxes.map(({ id, label }) => (
                                <option key={id} value={id}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    ) : (
                        <span title={mailbox?.label} className="truncate">
                            {mailbox?.label}
                        </span>
                    )}
                </span>
            </div>
            <Problem>{errorOf('accountId')}</Problem>
            <div className={row}>
                <span className={name}>{label('to')}</span>
                {isMassSend ? (
                    <span className="flex h-10 min-w-0 flex-1 items-center max-sm:h-12">
                        <span className="inline-flex items-center rounded-md bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700 max-sm:hidden dark:bg-white/10 dark:text-gray-200">
                            {counted('composer.counts.summary', massRecipients.length)}
                        </span>
                        <button type="button" className="flex min-h-12 min-w-0 flex-1 items-center justify-between gap-2 text-start text-base sm:hidden" onClick={onPickRecipients}>
                            <span className="truncate">{massRecipients.length === 0 ? t('composer.mass_send.add_recipients') : counted('composer.counts.recipients', massRecipients.length)}</span>
                            <ChevronRight className="size-5 shrink-0 text-gray-400" />
                        </button>
                    </span>
                ) : (
                    <>
                        <div data-composer-to="" className="min-w-0 flex-1">
                            {recipients('to')}
                        </div>
                        <span className="ei-composer-copies flex h-10 shrink-0 items-center space-x-2 tablet:-mr-2 tablet:space-x-0 text-xs font-medium text-gray-500 dark:text-gray-400">
                            {(['cc', 'bcc'] as const).map((field) => (
                                <button
                                    key={field}
                                    type="button"
                                    aria-pressed={copies[field]}
                                    className="tablet:h-11 tablet:min-w-11 transition hover:text-gray-700 aria-pressed:text-primary-600 dark:hover:text-gray-200 dark:aria-pressed:text-primary-400"
                                    onClick={() => {
                                        setCopies({ ...copies, [field]: !copies[field] });

                                        // A row out of sight must not send copies.
                                        if (copies[field]) {
                                            change({ [field]: [] });
                                        }
                                    }}
                                >
                                    {label(field)}
                                </button>
                            ))}
                        </span>
                    </>
                )}
            </div>
            <Problem>{errorOf(isMassSend ? 'massRecipients' : 'to')}</Problem>
            {(['cc', 'bcc'] as const).map(
                (field) =>
                    copies[field] && (
                        <Fragment key={field}>
                            <div className={row}>
                                <span className={name}>{label(field)}</span>
                                <div className="min-w-0 flex-1">{recipients(field)}</div>
                            </div>
                            <Problem>{errorOf(field)}</Problem>
                        </Fragment>
                    ),
            )}
            <div className="border-b border-gray-100 dark:border-white/5">
                <label className={row}>
                    <span className={name}>{label('subject')}</span>
                    <input
                        id="email-composer-subject"
                        type="text"
                        value={draft.subject ?? ''}
                        placeholder={label('subject_placeholder')}
                        className="h-10 w-full min-w-0 flex-1 border-0 bg-transparent p-0 text-sm/10 text-foreground shadow-none outline-none placeholder:text-gray-400 focus:ring-0"
                        onChange={(event) => change({ subject: event.target.value })}
                    />
                </label>
                <Problem>{errorOf('subject')}</Problem>
            </div>
        </div>
    );
}

export function Problem({ className, children }: { className?: string; children: ReactNode }) {
    return children ? (
        <p role="alert" className={cn('pb-1 text-xs text-destructive', className)}>
            {children}
        </p>
    ) : null;
}
