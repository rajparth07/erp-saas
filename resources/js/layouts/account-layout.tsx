import type { ReactNode } from 'react';
import { NavUser } from '@/components/nav-user';
import { signOutBusinessUser } from '@/components/shell/business-portal-shell';
import { BusinessSwitcher } from '@/components/shell/business-switcher';
import { CommandPalette } from '@/components/shell/command-palette';
import { ShellFrame } from '@/components/shell/shell-frame';
import { edit as profile } from '@/routes/profile';
import type { BreadcrumbItem, ShellNavItem } from '@/types';

/**
 * Pages of a signed-in business user outside any business: choosing a business and account
 * settings. Shows no business data.
 */
export default function AccountLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: ReactNode;
}) {
    const navigation: ShellNavItem[] = [
        {
            title: 'Businesses',
            href: '/businesses?choose=1',
            icon: 'businesses',
        },
        { title: 'Account settings', href: profile.url(), icon: 'account' },
    ];

    return (
        <ShellFrame
            label="Your account"
            navLabel="Account"
            navigation={navigation}
            homeHref="/businesses?choose=1"
            breadcrumbs={breadcrumbs}
            topBarStart={<BusinessSwitcher current={null} />}
            topBarEnd={
                <CommandPalette
                    navigation={navigation}
                    account={{
                        kind: 'business-user',
                        settingsHref: profile.url(),
                        onSignOut: signOutBusinessUser,
                    }}
                />
            }
            userMenu={<NavUser />}
        >
            {children}
        </ShellFrame>
    );
}
