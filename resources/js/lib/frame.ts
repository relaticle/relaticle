import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import type { PageRecord } from '../components/chat/Conversation';
import { request } from './http';
import type { Strings } from './strings';
import type { UpgradeOffer } from './upgrade';

export type MenuRow = { name: string; label: string; icon: string; url: string; isNewTab: boolean; isPost: boolean };
export type Workspace = { name: string; image: string | null };
export type Favorite = { id: string; name: string; kind: string; icon: string; image: string | null; isRound: boolean; url: string | null };
export type Folder = { id: string; name: string; items: Favorite[] };
export type Chat = { id: string; title: string; url: string; renameUrl: string; deleteUrl: string };

// What a member has to know on every page, with a frame around it or without.
export type MemberSession = {
    impersonated: { text: string; stopUrl: string } | null;
    deletion: { text: string; canCancel: boolean } | null;
    timezoneUrl: string | null;
};

export type Frame = {
    workspace: Workspace & { id: string };
    workspaces: (Workspace & { url: string })[];
    workspaceMenu: { before: MenuRow[]; after: MenuRow[] };
    user: { id: string; name: string; image: string };
    userMenu: MenuRow[][];
    navigation: { label: string | null; items: { label: string; icon: string; url: string; isActive: boolean }[] }[];
    tabs: { name: string; label: string; icon: string; url: string; isActive: boolean }[];
    url: string;
    settingsUrl: string;
    reactPages: string[];
    canInvite: boolean;
    hasEmail: boolean;
    billing: { label: string; action: string; isUrgent: boolean; url: string | null; modal: string | null } | null;
    upgrade: UpgradeOffer | null;
    strings: Strings;
} & MemberSession;

export type Guide = {
    steps: { key: string; label: string; icon: string; url: string; isDone: boolean }[];
    sync: { percent: number | null } | null;
    hasSampleData: boolean;
    canRemoveSampleData: boolean;
};

export type Invitation = { id: string; url: string; image: string | null; heading: string; text: string; email: string; members: string; role: string | null; accept: string };

export type FramePage = {
    frame: Frame;
    favorites: (Folder | Favorite)[];
    chats: { items: Chat[]; hasMore: boolean };
    guide: Guide | null;
    invitation: Invitation | null;
    chatRecord: PageRecord;
};

export const useFramePage = () => usePage<FramePage>().props;
export const useFrame = () => useFramePage().frame;

// A note or a task has no page of its own. Its address is a form on the page of its list.
export const isCurrent = (url: string | null) => {
    if (url === null) {
        return false;
    }

    const { pathname, search } = new URL(url, window.location.href);

    return search === '' && pathname === window.location.pathname;
};

// Every page that is not in React loads its own document.
export const isReactPage = (url: string, patterns: Frame['reactPages']) => {
    const { origin, pathname } = new URL(url, window.location.href);

    return origin === window.location.origin && patterns.some((pattern) => new RegExp(pattern).test(pathname));
};

// Only somebody who never chose a time zone has the address.
export const useTimezone = (url: string | null) =>
    useEffect(() => {
        if (url) {
            void request(url, { method: 'POST', body: { timezone: Intl.DateTimeFormat().resolvedOptions().timeZone } }).catch(() => {});
        }
    }, [url]);

export const useIsHome = () => usePage().component === 'Home/Index';
export const useIsChat = () => usePage().component === 'Chats/Show';
