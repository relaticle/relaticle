import type { ChatClient } from '../../lib/chat';
import type { Creatable } from '../frame/CreateMenu';
import type { MailProvider } from '../emails/ConnectButtons';
import type { Tone } from '../ToneBadge';

export type DayMeeting = { id: string; title: string; tone: Tone; at: string; time: string; isAllDay: boolean; isNow: boolean; isPast: boolean };

export type Day = {
    day: string;
    prefix: string;
    date: string;
    connect: MailProvider[] | null;
    import: { title: string; description: string; counts: string[]; percent: number | null } | null;
    items: DayMeeting[] | null;
    next: string | null;
};

export type MyTask = { id: string; title: string; company: string | null; url: string; due: { date: string; full: string; text: string; isPressing: boolean } | null };

export type HomePage = {
    greeting: string;
    chat: ChatClient;
    meetings: Day | null;
    tasks: { items: MyTask[]; canTick: boolean; canUpdate: boolean; canCreate: boolean };
    creatable: Creatable[];
    urls: { chat: string; tasks: string; myTasks: string; calendarSettings: string };
};
