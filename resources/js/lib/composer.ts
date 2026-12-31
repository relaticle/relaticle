import { useEffect, useRef, useState } from 'react';
import type { ReplyMode } from './emails';
import { useFrame } from './frame';
import { request } from './http';
import { csrfToken } from './page-request';
import { translator, type Strings } from './strings';
import { isSessionOver } from './session';
import { fieldErrors, showToast, tellFailure, tellProblem, type Toast } from './toast';

export const COMPOSER_OPENED = 'composer:open';
export const EMAIL_SENT = 'composer:sent';
// A draft, an email in the outbox or a template was made, changed or removed here.
export const EMAILS_CHANGED = 'composer:changed';

const tellEmailsChanged = () => window.dispatchEvent(new CustomEvent(EMAILS_CHANGED));

// Without a start the email begins with what the open page knows.
export const openComposer = (start: Start | null = null) => window.dispatchEvent(new CustomEvent(COMPOSER_OPENED, { detail: start }));

const CLIENT_KEPT_FOR = 5 * 60 * 1000;
// A page that is going away may send this much and no files.
const MAX_FAREWELL_BYTES = 60_000;
// The parts of an email that show what is wrong with them.
const FIELDS = ['accountId', 'to', 'cc', 'bcc', 'massRecipients', 'subject', 'bodyHtml', 'attachments', 'files'];

export type Recipient = { personId: string; email: string; name: string };
export type SavedFile = { id: string; filename: string; size: number };
export type Draft = {
    draftId: string | null;
    accountId: string | null;
    signatureId: string | null;
    sourceEmailId: string | null;
    replyMode: ReplyMode | null;
    linkRecordType: string | null;
    linkRecordId: string | null;
    to: string[];
    cc: string[];
    bcc: string[];
    isMassSend: boolean;
    massRecipients: Recipient[];
    subject: string | null;
    bodyHtml: string;
    savedAttachments: SavedFile[];
    prefilledTo: string[];
    prefilledSubject: string | null;
};

export type Addressee = {
    type: 'person' | 'company_team' | 'email';
    id: string;
    label: string;
    description: string | null;
    email?: string;
    emails?: string[];
    countLabel?: string;
    avatarUrl: string | null;
    iconPath: string | null;
    circular: boolean;
};

export type Mailbox = { id: string; label: string; email: string; image: string; signatureId: string | null; grantUrl: string | null };
export type Signature = { id: string; mailboxId: string; name: string; html: string };
export type Choices = { mailboxes: Mailbox[]; signatures: Signature[]; templates: { id: string; name: string }[] };
export type ComposerClient = {
    people: Addressee[];
    suggestions: string[];
    personIcon: string;
    variables: Record<string, string>;
    files: { accept: string; maxBytes: number; maxTotalBytes: number; downloadUrl: string };
    outboxUrl: string;
    form: Strings;
};

export type Start = { draftId?: string; to?: string[]; massSend?: boolean; recipients?: Recipient[]; linkRecordType?: string | null; linkRecordId?: string | null };
type Opened = { draft: Draft | null; notices: Toast[]; choices: Choices };
type Sent = { isSent: boolean; notice: Toast; emailId?: string; undoSeconds?: number | null };

// `text` counts how often the text was replaced from outside the editor.
export type OpenEmail = { draft: Draft; choices: Choices; client: ComposerClient; files: File[]; errors: Record<string, string>; text: number };

let kept: { url: string; at: number; client: Promise<ComposerClient> } | null = null;

const readClient = (url: string) => {
    if (kept?.url !== url || Date.now() - kept.at > CLIENT_KEPT_FOR) {
        const client = request<ComposerClient>(url);

        kept = { url, at: Date.now(), client };
        client.catch(() => (kept = null));
    }

    return kept.client;
};

const formOf = ({ draft, files }: OpenEmail) => {
    const form = new FormData();

    form.append('draft', JSON.stringify(draft));
    form.append('fileCount', String(files.length));
    files.forEach((file) => form.append('files[]', file));

    return form;
};

const sizeOf = ({ draft, files }: OpenEmail) => [...draft.savedAttachments, ...files].reduce((total, { size }) => total + size, 0);

export const fileSize = (bytes: number) => {
    const units = ['B', 'KB', 'MB'];
    const step = bytes > 0 ? Math.min(Math.floor(Math.log(bytes / 0.9) / Math.log(1024)), units.length - 1) : 0;

    return `${Math.round(bytes / 1024 ** step)} ${units[step]}`;
};

// The signature is one block at the end of the text, known by the id of the signature.
export const withSignature = (html: string, id: string | null) => {
    const { body } = new DOMParser().parseFromString(html, 'text/html');

    body.querySelectorAll('[data-type=customBlock][data-id=signature]').forEach((block) => block.remove());

    if (id) {
        const block = document.createElement('div');

        Object.assign(block.dataset, { type: 'customBlock', id: 'signature', config: JSON.stringify({ signature_id: id }) });
        body.append(block);
    }

    return body.innerHTML;
};

// One email while it is written. The window and the reply under a message each hold their own.
export function useEmail() {
    const frame = useFrame();
    const url = `${frame.url}/composer`;
    const [email, setEmail] = useState<OpenEmail | null>(null);
    const [busy, setBusy] = useState<'opening' | 'sending' | null>(null);
    const latest = useRef<OpenEmail | null>(null);
    const round = useRef(0);

    const put = (next: OpenEmail | null) => {
        latest.current = next;
        setEmail(next);
    };

    const patch = (part: Partial<OpenEmail>) => latest.current && put({ ...latest.current, ...part });
    const change = (part: Partial<Draft>) => latest.current && patch({ draft: { ...latest.current.draft, ...part } });
    const replaceText = (part: Partial<Draft>) => latest.current && put({ ...latest.current, draft: { ...latest.current.draft, ...part }, text: latest.current.text + 1 });

    const open = async (ask: () => Promise<Opened>) => {
        const asked = ++round.current;

        setBusy('opening');

        try {
            const [client, { draft, notices, choices }] = await Promise.all([readClient(url), ask()]);

            if (asked !== round.current) {
                return false;
            }

            put(draft && { draft, choices, client, files: [], errors: {}, text: 0 });
            notices.forEach(showToast);

            return draft !== null;
        } catch {
            tellFailure();

            return false;
        } finally {
            if (asked === round.current) {
                setBusy(null);
            }
        }
    };

    const compose = ({ draftId, to = [], massSend = false, recipients = [], linkRecordType = null, linkRecordId = null }: Start) => {
        const body = new FormData();

        body.append('draft', JSON.stringify({ draftId, to, isMassSend: massSend, massRecipients: recipients, linkRecordType, linkRecordId }));

        return open(() => request<Opened>(url, { method: 'POST', body }));
    };

    // Puts the email away and keeps it as a draft. An email that could not be saved stays open.
    const save = async () => {
        const closing = latest.current;

        if (!closing) {
            return true;
        }

        if (busy === 'sending') {
            return false;
        }

        put(null);

        try {
            const { notices } = await request<{ notices: Toast[] }>(`${url}/drafts`, { method: 'POST', body: formOf(closing) });

            notices.forEach(showToast);
            tellEmailsChanged();

            return true;
        } catch (failure) {
            put(latest.current ?? closing);
            tellProblem(failure);

            return false;
        }
    };

    const discard = () => {
        const draftId = latest.current?.draft.draftId;

        put(null);

        if (draftId) {
            request(`${url}/drafts/${draftId}`, { method: 'DELETE' }).then(tellEmailsChanged).catch(tellFailure);
        }
    };

    const undo = async (id: string) => {
        showToast(await request<Toast>(`${url}/emails/${id}`, { method: 'DELETE' }));
        tellEmailsChanged();
    };

    const send = async () => {
        if (!latest.current || busy) {
            return;
        }

        const t = translator(frame.strings);

        setBusy('sending');
        patch({ errors: {} });

        try {
            const { isSent, notice, emailId, undoSeconds } = await request<Sent>(`${url}/emails`, { method: 'POST', body: formOf(latest.current) });

            showToast({
                ...notice,
                ...(emailId && undoSeconds ? { time: undoSeconds * 1000, action: { label: t('composer.undo'), run: () => void undo(emailId).catch(tellFailure) } } : {}),
            });

            if (isSent) {
                put(null);
                window.dispatchEvent(new CustomEvent(EMAIL_SENT, { detail: { emailId } }));
                tellEmailsChanged();
            }
        } catch (failure) {
            patch({ errors: fieldErrors(failure, FIELDS) });
        } finally {
            setBusy(null);
        }
    };

    const attach = (chosen: File[]) => {
        if (!latest.current) {
            return;
        }

        const t = translator(frame.strings);
        const { accept, maxBytes, maxTotalBytes } = latest.current.client.files;
        const refused: Record<string, string[]> = {};
        const taken: File[] = [];
        let total = sizeOf(latest.current);

        for (const file of chosen) {
            const isKnown = accept.split(',').some((extension) => file.name.toLowerCase().endsWith(extension));
            const reason = file.size > maxBytes || total + file.size > maxTotalBytes ? 'attachment_too_large' : file.size === 0 ? 'attachment_empty' : isKnown ? null : 'attachment_type_not_allowed';

            if (reason) {
                (refused[reason] ??= []).push(file.name);
            } else {
                taken.push(file);
                total += file.size;
            }
        }

        patch({ files: [...latest.current.files, ...taken] });
        Object.entries(refused).forEach(([reason, names]) =>
            showToast({
                status: 'warning',
                title: t(`composer.notifications.${reason}.title`),
                body: t(`composer.notifications.${reason}.body`, { files: names.join(', '), max: fileSize(maxBytes), total: fileSize(maxTotalBytes) }),
            }),
        );
    };

    const removeSavedFile = async (id: string) => {
        const { draftId } = latest.current!.draft;

        try {
            // Until a draft exists these are the files a forward would bring along, and nothing is stored for them yet.
            if (draftId) {
                await request(`${url}/drafts/${draftId}/files/${id}`, { method: 'DELETE' });
            }

            change({ savedAttachments: latest.current?.draft.savedAttachments.filter((file) => file.id !== id) ?? [] });
        } catch {
            tellFailure();
        }
    };

    const sign = (signatureId: string | null) => latest.current && replaceText({ signatureId, bodyHtml: withSignature(latest.current.draft.bodyHtml, signatureId) });

    const pickMailbox = ({ id, signatureId }: Mailbox) => {
        change({ accountId: id });
        sign(signatureId);
    };

    const applyTemplate = async (id: string) => {
        try {
            replaceText(await request<Pick<Draft, 'subject' | 'bodyHtml'>>(`${url}/templates/${id}/text`, { method: 'POST', body: formOf({ ...latest.current!, files: [] }) }));
        } catch (failure) {
            tellProblem(failure);
        }
    };

    const findRecipients = async (body: { company: string } | { addresses: string[] }) => (await request<{ recipients: Recipient[] }>(`${url}/recipients`, { method: 'POST', body })).recipients;

    const addRecipients = (recipients: Recipient[]) => {
        const listed = latest.current?.draft.massRecipients ?? [];

        change({ massRecipients: [...listed, ...recipients.filter(({ personId }) => !listed.some((other) => other.personId === personId))] });
    };

    const addAddressee = async ({ type, id, label, email = '' }: Addressee) => {
        try {
            addRecipients(type === 'company_team' ? await findRecipients({ company: id }) : [{ personId: id, name: label, email }]);
        } catch {
            tellFailure();
        }
    };

    const setMassSend = async (isMassSend: boolean) => {
        const { to, massRecipients } = latest.current!.draft;

        if (!isMassSend) {
            change({ isMassSend, massRecipients: [], to: massRecipients.map(({ email }) => email) });

            return;
        }

        try {
            change({ isMassSend, massRecipients: to.length > 0 ? await findRecipients({ addresses: to }) : [], to: [], cc: [], bcc: [] });
        } catch {
            tellFailure();
        }
    };

    // Where the caller shows the refusal beside the fields, it gets it back.
    const create = async (kind: 'templates' | 'signatures', body: object) => {
        const { id, notice, choices } = await request<{ id?: string; notice: Toast; choices: Choices }>(`${url}/${kind}`, { method: 'POST', body });

        patch({ choices });
        showToast(notice);
        tellEmailsChanged();

        if (id) {
            sign(id);
        }
    };

    // Every page React does not draw loads a new document, and the email in progress must not go with the old one.
    useEffect(() => {
        const warn = (event: BeforeUnloadEvent) => {
            if (latest.current && (isSessionOver() || latest.current.files.length > 0 || JSON.stringify(latest.current.draft).length > MAX_FAREWELL_BYTES)) {
                event.preventDefault();
            }
        };

        const leave = () => {
            if (latest.current) {
                void fetch(`${url}/drafts`, { method: 'POST', keepalive: true, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() }, body: formOf(latest.current) });
                put(null);
            }
        };

        window.addEventListener('beforeunload', warn);
        window.addEventListener('pagehide', leave);

        return () => {
            window.removeEventListener('beforeunload', warn);
            window.removeEventListener('pagehide', leave);
        };
    }, [url]);

    return {
        email,
        url,
        isOpening: busy === 'opening',
        isSending: busy === 'sending',
        compose,
        reply: (id: string, mode: ReplyMode) => open(() => request<Opened>(`${url}/replies/${id}`, { method: 'POST', body: { mode } })),
        resume: (id: string) => open(() => request<Opened>(`${url}/replies/${id}`)),
        save,
        discard,
        send,
        change,
        attach,
        removeFile: (file: File) => patch({ files: latest.current?.files.filter((other) => other !== file) ?? [] }),
        removeSavedFile,
        sign,
        pickMailbox,
        applyTemplate,
        addAddressee,
        setMassSend,
        create,
    };
}

export type EmailState = ReturnType<typeof useEmail>;
