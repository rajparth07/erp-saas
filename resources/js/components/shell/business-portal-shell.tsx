import { router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { NavUser } from '@/components/nav-user';
import { BusinessSwitcher } from '@/components/shell/business-switcher';
import { CommandPalette } from '@/components/shell/command-palette';
import { NotificationBell } from '@/components/shell/notification-bell';
import { ShellFrame } from '@/components/shell/shell-frame';
import { logout } from '@/routes';
import { edit as profile } from '@/routes/profile';
import { PortalLabels } from '@/types/generated/enums';
import type { BreadcrumbItem, PortalKey } from '@/types';

export function signOutBusinessUser(): void {
    router.flushAll();
    router.post(logout.url());
}

/**
 * Chrome shared by the three business portals: the server-built navigation of this portal,
 * business switcher, command palette and notification bell. Each portal layout decides its own
 * label and density; this never shows another portal's navigation.
 */
export function BusinessPortalShell({
    expected,
    navLabel,
    touch = false,
    breadcrumbs,
    children,
}: {
    /** The portal this layout belongs to. */
    expected: PortalKey;
    navLabel: string;
    touch?: boolean;
    breadcrumbs?: BreadcrumbItem[];
    children: ReactNode;
}) {
    const { portal } = usePage().props;

    // The server shares the portal of the current route; a mismatch means the page was given the
    // wrong layout. Render no navigation rather than another portal's.
    const current = portal && portal.key === expected ? portal : null;
    const prefix = {
        app: 'app',
        manufacturer: 'portal',
        warehouse: 'warehouse',
    }[expected];
    const navigation = current?.navigation ?? [];

    return (
        <ShellFrame
            label={PortalLabels[expected]}
            navLabel={navLabel}
            navigation={navigation}
            homeHref={navigation[0]?.href ?? '/businesses'}
            breadcrumbs={breadcrumbs}
            touch={touch}
            topBarStart={
                <BusinessSwitcher
                    current={
                        current
                            ? {
                                  slug: current.business.slug,
                                  name: current.business.name,
                                  portal: current.key,
                              }
                            : null
                    }
                />
            }
            topBarEnd={
                <>
                    <CommandPalette
                        navigation={navigation}
                        account={{
                            kind: 'business-user',
                            settingsHref: profile.url(),
                            onSignOut: signOutBusinessUser,
                        }}
                    />
                    {current && (
                        <NotificationBell
                            href={`/${prefix}/${current.business.slug}/notifications`}
                            unread={current.notifications.unread}
                        />
                    )}
                </>
            }
            userMenu={<NavUser />}
        >
            {children}
        </ShellFrame>
    );
}
