import { usePage } from '@inertiajs/react';
import type { PageRecord } from '../components/chat/Conversation';
import type { Strings } from './strings';

export type MenuRow = { name: string; label: string; icon: string; url: string; isNewTab: boolean; isPost: boolean };
export type Workspace = { name: string; image: string | null };
export type Favorite = { id: string; name: string; kind: string; icon: string; image: string | null; isRound: boolean; url: string | null };
export type Folder = { id: string; name: string; items: Favorite[] };
export type Chat = { id: string; title: string; url: string; renameUrl: string; deleteUrl: string };

export type Frame = {
    workspace: Workspace;
    workspaces: (Workspace & { url: string })[];
    workspaceMenu: { before: MenuRow[]; after: MenuRow[] };
    user: { id: string; name: string; image: string };
    userMenu: MenuRow[][];
    navigation: { label: string | null; items: { label: string; icon: string; url: string; isActive: boolean }[] }[];
    tabs: { name: string; label: string; icon: string; url: string; isActive: boolean }[];
    url: string;
    companiesUrl: string;
    canInvite: boolean;
    hasEmail: boolean;
    billing: { label: string; action: string; isUrgent: boolean; url: string | null; modal: string | null } | null;
    strings: Strings;
};

export type FramePage = { frame: Frame; favorites: (Folder | Favorite)[]; chats: { items: Chat[]; hasMore: boolean }; chatRecord: PageRecord };

export const useFramePage = () => usePage<FramePage>().props;
export const useFrame = () => useFramePage().frame;

const pathOf = (url: string) => new URL(url, window.location.href).pathname;

export const isCurrent = (url: string | null) => url !== null && pathOf(url) === window.location.pathname;

// Companies are React pages, except their import. Every other page still loads its own document.
export const isReactPage = (url: string, companiesUrl: string) => {
    const path = pathOf(url);
    const companies = pathOf(companiesUrl);

    return path === companies || (path.startsWith(`${companies}/`) && path !== `${companies}/import`);
};
