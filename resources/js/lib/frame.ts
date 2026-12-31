import { router, usePage } from '@inertiajs/react';
import type { PageRecord } from '../components/chat/Conversation';
import type { Strings } from './strings';
import type { UpgradeOffer } from './upgrade';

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
    reactUrls: { pages: string[]; sections: string[] };
    canInvite: boolean;
    hasEmail: boolean;
    billing: { label: string; action: string; isUrgent: boolean; url: string | null; modal: string | null } | null;
    upgrade: UpgradeOffer | null;
    deletion: { text: string; canCancel: boolean } | null;
    impersonated: { text: string; stopUrl: string } | null;
    timezoneUrl: string | null;
    strings: Strings;
};

export type Guide = {
    steps: { key: string; label: string; icon: string; url: string; isDone: boolean }[];
    sync: { percent: number | null } | null;
    hasSampleData: boolean;
    canRemoveSampleData: boolean;
};

export type Invitation = { id: string; image: string | null; heading: string; text: string; email: string; members: string; role: string | null; accept: string };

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

const pathOf = (url: string) => new URL(url, window.location.href).pathname;

export const isCurrent = (url: string | null) => url !== null && pathOf(url) === window.location.pathname;

// The import of a section is not in React yet. Every page that is not in React loads its own document.
export const isReactPage = (url: string, { pages, sections }: Frame['reactUrls']) => {
    const path = pathOf(url);

    return pages.map(pathOf).includes(path) || sections.map(pathOf).some((section) => path === section || (path.startsWith(`${section}/`) && path !== `${section}/import`));
};

export const goTo = (url: string, reactUrls: Frame['reactUrls']) => {
    if (isReactPage(url, reactUrls)) {
        router.visit(url);
    } else {
        window.location.assign(url);
    }
};

export const useIsHome = () => usePage().component === 'Home/Index';
