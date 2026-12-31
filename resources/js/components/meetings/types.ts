import type { FormRequest } from '../../lib/record-form';
import type { Rows } from '../table/types';
import type { Tone } from '../ToneBadge';

export type StatusBadge = { label: string; tone: Tone };

export type MeetingRow = {
    id: string;
    title: string;
    time: string;
    attendees: { shown: { src: string; alt: string; tooltip: string }[]; more: number; moreNames: string | null };
    status: StatusBadge;
    response: StatusBadge;
};

export type MeetingRows = Omit<Rows, 'data' | 'palettes'> & { data: MeetingRow[]; hidden: { heading: string; description: string } | null; canUnlink: boolean };

export type LinkedRecord = { id: string; entity: FormRequest['entity'] | 'opportunity'; name: string; kind: string; icon: string; url: string | null };

export type Answer = 'accepted' | 'tentative' | 'declined';

export type Meeting = {
    id: string;
    title: string;
    isPast: boolean;
    month: string;
    day: string;
    time: {
        start_date: string;
        start_time: string | null;
        end_time: string | null;
        end_date: string | null;
        duration: string | null;
        all_day: boolean;
        datetime: string;
        relative: string | null;
        timezone: string | null;
    };
    response: StatusBadge & { value: Answer | 'needsAction' };
    canRespond: boolean;
    joinUrl: string | null;
    place: { location: string | null; location_url: string | null; calendar_url: string | null };
    attendees: { name: string; email: string | null; image: string; isHost: boolean; response: StatusBadge | null; url: string | null }[];
    linked: LinkedRecord[];
    canLink: boolean;
    description: string | null;
};
