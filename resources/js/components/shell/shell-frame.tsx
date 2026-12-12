import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { AppMark } from '@/components/shell/app-mark';
import { navIcon } from '@/components/shell/nav-icons';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarTrigger,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem, ShellNavItem } from '@/types';

/**
 * The frame every signed-in layout is built from: a collapsible sidebar (a sheet on small
 * screens) with the server-built navigation, and a top bar. Each portal layout passes its own
 * navigation, label and top-bar controls; the frame itself knows nothing about portals.
 */
export function ShellFrame({
    label,
    navLabel,
    navigation,
    homeHref,
    breadcrumbs = [],
    topBarStart,
    topBarEnd,
    userMenu,
    banner,
    touch = false,
    children,
}: {
    /** Shown under the app name, e.g. "Owner/Admin". */
    label: string;
    navLabel: string;
    navigation: ShellNavItem[];
    homeHref: string;
    breadcrumbs?: BreadcrumbItem[];
    topBarStart?: ReactNode;
    topBarEnd?: ReactNode;
    userMenu: ReactNode;
    banner?: ReactNode;
    /** Larger targets for touch screens and scanners (warehouse). */
    touch?: boolean;
    children: ReactNode;
}) {
    const { isCurrentUrl } = useCurrentUrl();

    return (
        <AppShell variant="sidebar">
            <Sidebar collapsible="icon" variant="inset">
                <SidebarHeader>
                    <SidebarMenu>
                        <SidebarMenuItem>
                            <SidebarMenuButton size="lg" asChild>
                                <Link href={homeHref} prefetch>
                                    <AppMark subtitle={label} />
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarHeader>
                <SidebarContent>
                    <SidebarGroup className="px-2 py-0">
                        <SidebarGroupLabel>{navLabel}</SidebarGroupLabel>
                        <SidebarMenu>
                            {navigation.map((item) => {
                                const Icon = navIcon(item.icon);

                                return (
                                    <SidebarMenuItem key={item.href}>
                                        <SidebarMenuButton
                                            asChild
                                            size={touch ? 'lg' : 'default'}
                                            isActive={isCurrentUrl(item.href)}
                                            tooltip={{ children: item.title }}
                                        >
                                            <Link href={item.href} prefetch>
                                                <Icon aria-hidden />
                                                <span>{item.title}</span>
                                            </Link>
                                        </SidebarMenuButton>
                                    </SidebarMenuItem>
                                );
                            })}
                        </SidebarMenu>
                    </SidebarGroup>
                </SidebarContent>
                <SidebarFooter>{userMenu}</SidebarFooter>
            </Sidebar>
            <AppContent variant="sidebar" className="min-w-0 overflow-x-clip">
                {banner}
                <header
                    className={cn(
                        'sticky top-0 z-10 flex shrink-0 items-center gap-2 border-b border-sidebar-border/60 bg-background/95 px-4 backdrop-blur supports-[backdrop-filter]:bg-background/80',
                        touch ? 'h-16' : 'h-14',
                    )}
                >
                    <SidebarTrigger className="-ml-1" />
                    {topBarStart}
                    <div className="hidden min-w-0 lg:block">
                        <Breadcrumbs breadcrumbs={breadcrumbs} />
                    </div>
                    <div className="ml-auto flex items-center gap-1.5">
                        {topBarEnd}
                    </div>
                </header>
                <main id="main" className="flex flex-1 flex-col">
                    {children}
                </main>
            </AppContent>
        </AppShell>
    );
}
