export type PortalKey = 'app' | 'manufacturer' | 'warehouse';

export type PortalNavItem = {
    title: string;
    href: string;
    /** Icon key; unknown keys fall back to the dashboard icon. */
    icon: string;
};

/** Shared by the server on portal pages (HandleInertiaRequests::portal), null elsewhere. */
export type PortalProps = {
    key: PortalKey;
    business: { name: string; slug: string };
    navigation: PortalNavItem[];
    /** Unread in-app notifications of the user in this business. */
    notifications: { unread: number };
} | null;
