import type { Portal } from '@/types/generated/enums';

export type PortalKey = Portal;

export type ShellNavItem = {
    title: string;
    href: string;
    /** Icon key; unknown keys fall back to the dashboard icon. */
    icon: string;
};

/** @deprecated use ShellNavItem */
export type PortalNavItem = ShellNavItem;

/** Shared by the server on business portal pages (HandleInertiaRequests::portal), null elsewhere. */
export type PortalProps = {
    key: PortalKey;
    business: { name: string; slug: string };
    navigation: ShellNavItem[];
    /** Unread in-app notifications of the user in this business. */
    notifications: { unread: number };
} | null;

/** Shared on platform admin pages, null elsewhere. */
export type PlatformProps = {
    navigation: ShellNavItem[];
} | null;

/** One entry of the business switcher (GET /businesses/switcher). */
export type SwitcherBusiness = {
    name: string;
    slug: string;
    status: string;
    url: string;
    portals: { key: PortalKey; label: string; url: string }[];
};
