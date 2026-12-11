import { Link, usePage } from '@inertiajs/react';
import {
    Activity,
    Building2,
    KeyRound,
    LayoutGrid,
    ShieldCheck,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { NavItem, PortalProps } from '@/types';

const icons: Record<string, LucideIcon> = {
    dashboard: LayoutGrid,
    team: Users,
    roles: KeyRound,
    settings: ShieldCheck,
    activity: Activity,
};

const portalLabels: Record<string, string> = {
    app: 'Owner/Admin',
    manufacturer: 'Manufacturer portal',
    warehouse: 'Warehouse/Dispatch',
};

export function AppSidebar() {
    const { portal } = usePage<{ portal: PortalProps }>().props;

    // Inside a business the menu comes from the server, already filtered by permission.
    const items: NavItem[] = portal
        ? portal.navigation.map((item) => ({
              title: item.title,
              href: item.href,
              icon: icons[item.icon] ?? LayoutGrid,
          }))
        : [{ title: 'Businesses', href: '/businesses', icon: Building2 }];

    const home = portal
        ? (portal.navigation[0]?.href ?? '/businesses')
        : '/businesses';

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={home} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                    {portal && (
                        <SidebarMenuItem>
                            <SidebarMenuButton
                                asChild
                                tooltip={{ children: 'Switch business' }}
                            >
                                <Link href="/businesses?choose=1">
                                    <Building2 />
                                    <span className="flex min-w-0 flex-col leading-tight">
                                        <span className="truncate font-medium">
                                            {portal.business.name}
                                        </span>
                                        <span className="truncate text-xs text-muted-foreground">
                                            {portalLabels[portal.key]}
                                        </span>
                                    </span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    )}
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain
                    items={items}
                    label={portal ? 'Business' : 'Account'}
                />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
