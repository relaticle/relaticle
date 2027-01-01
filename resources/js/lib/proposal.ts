import { useRef, useState } from 'react';
import type { Country, FormField } from '../components/form/types';
import { announce } from '../../../packages/Chat/resources/js/chat/events';
import { useChat } from './chat';
import { Refused, request } from './http';
import { tellFailure } from './toast';
import { useWindowEvent } from './window-event';

export type ProposedRow = {
    label?: string;
    code?: string;
    type?: string;
    icon?: string;
    glyph: string | null;
    before: string | null;
    text: string | null;
    values: string[];
    parts: { text: string; isNew: boolean }[];
    isLong: boolean;
    canEdit: boolean;
    hidesLabel?: boolean;
    isOpen?: boolean;
    canLeaveOut?: boolean;
    isLeftOut?: boolean;
};

export type ProposedLine = { pairs: ProposedRow[]; long: ProposedRow[]; editing: ProposedRow | null };
type Repeat = { text: string; url: string };

export type ProposedItem = {
    index: number;
    label: string;
    line: ProposedLine;
    isLeftOut: boolean;
    linkedFrom: string | null;
    overwrite: string | null;
    repeat: Repeat | null;
};

export type ProposedStep = {
    id: string;
    recordType: string;
    entityIcon: string | null;
    summary: string;
    name: string;
    verb: string | null;
    needsOwnApproval: boolean;
    isBatch: boolean;
    deletes: boolean;
    warnings: string[];
    overwrite: string | null;
    repeat: Repeat | null;
    groups: { title: string; items: ProposedItem[] }[];
    shared: ProposedLine | null;
    line: ProposedLine | null;
    rows: ProposedRow[];
    ownLine: { verb: string; recipient: string | null; rows: ProposedRow[] } | null;
    isLeftOut: boolean;
    isOut: boolean;
    taken: { note: string; keep: string; steps: string[] } | null;
};

type Button = { label: string; action: string; isBlocked: boolean; hint: string | null };

export type ProposalCard = {
    isPlan: boolean;
    header: { text: string; ownApprovals: number } | null;
    webAccess: { note: string; reason: string | null } | null;
    steps: ProposedStep[];
    primary: (Button & { isDestructive: boolean; hasShortcut: boolean }) | null;
    discard: Button;
    waitsToArm: boolean;
};

export type ProposalEditor = { field: FormField; value: unknown; countries: Country[] };

export type ProposalAnswer = {
    state: Record<string, unknown>;
    card: ProposalCard | null;
    openField: ProposalEditor | null;
    events: { name: string; detail: Record<string, unknown> }[];
    errors: Record<string, string>;
};

export type ProposalDock = Pick<ProposalAnswer, 'card' | 'openField' | 'errors'> & {
    running: string | null;
    hasFailed: boolean;
    imagesUrl: string;
    act: (act: string, detail?: object) => void;
    retry: () => void;
};

const NOTHING: ProposalAnswer = { state: {}, card: null, openField: null, events: [], errors: {} };

// The card that waits for a decision. The server remembers nothing between two clicks, so its state goes along each time.
export function useProposalDock(): ProposalDock {
    const chat = useChat();
    const [answer, setAnswer] = useState(chat.proposal ?? NOTHING);
    const [running, setRunning] = useState<string | null>(null);
    const [hasFailed, setHasFailed] = useState(false);
    const state = useRef<ProposalAnswer['state'] | null>(null);
    const line = useRef(Promise.resolve());
    const shown = useRef<object>({});

    const run = async (act: string, detail: object) => {
        setRunning(act);

        try {
            const next = await request<ProposalAnswer>(chat.client.proposalsUrl, { method: 'POST', body: { act, state: state.current, ...detail } });

            state.current = next.state;
            setAnswer(next);
            setHasFailed(false);
            next.events.forEach((event) => announce(event.name, { ...event.detail, context: chat.context }));
        } catch (failure) {
            if (failure instanceof Refused) {
                setAnswer((current) => ({ ...current, errors: { [current.openField ? 'field' : 'resolve']: Object.values(failure.errors)[0] ?? '' } }));
            } else {
                setHasFailed(act === 'show');
                tellFailure();
            }
        } finally {
            setRunning(null);
        }
    };

    const act = (name: string, detail: object = {}) => {
        line.current = line.current.then(() => run(name, detail));
    };

    useWindowEvent<{ context?: string; id: string | null; model: string | null }>('proposal:set-active', ({ context, id, model }) => {
        if (context !== chat.context) {
            return;
        }

        const isOpening = state.current === null;

        shown.current = { id, model };
        state.current ??= { ...chat.proposal?.state, model };

        // The chat came with the card it starts with.
        if (!isOpening || id !== (chat.proposal?.state.pendingActionId ?? null)) {
            act('show', shown.current);
        }
    });

    useWindowEvent<{ context?: string }>('proposal:create-current', ({ context }) => {
        if (context === chat.context) {
            act('approveFromKeyboard');
        }
    });

    return { card: answer.card, openField: answer.openField, errors: answer.errors, running, hasFailed, imagesUrl: chat.client.imagesUrl, act, retry: () => act('show', shown.current) };
}
