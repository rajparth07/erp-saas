import { usePage } from '@inertiajs/react';
import { ShieldAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { CommandPalette } from '@/components/shell/command-palette';
import {
    PlatformUserMenu,
    signOutPlatform,
} from '@/components/shell/platform-user-menu';
import { ShellFrame } from '@/components/shell/shell-frame';
import type { BreadcrumbItem } from '@/types';

/**
 * Platform admin interface (/platform): the internal console for running the SaaS platform
 * (businesses, plans, subscriptions, integration health). Separate accounts, guard and session
 * from business users; no business switcher, no business navigation, and no business's daily
 * operations.
 */
export default function PlatformLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: ReactNode;
}) {
    const { platform } = usePage().props;
    const navigation = platform?.navigation ?? [];

    return (
        <ShellFrame
            label="Platform admin"
            navLabel="Platform"
            navigation={navigation}
            homeHref={navigation[0]?.href ?? '/platform'}
            breadcrumbs={breadcrumbs}
            banner={
                <div className="flex items-center gap-2 border-b border-tone-warning-foreground/20 bg-tone-warning px-4 py-1.5 text-xs font-medium text-tone-warning-foreground">
                    <ShieldAlert aria-hidden className="size-3.5" />
                    Internal platform administration. Changes here affect every
                    business.
                </div>
            }
            topBarEnd={
                <CommandPalette
                    navigation={navigation}
                    account={{
                        kind: 'platform-admin',
                        onSignOut: signOutPlatform,
                    }}
                />
            }
            userMenu={<PlatformUserMenu />}
        >
            {children}
        </ShellFrame>
    );
}
