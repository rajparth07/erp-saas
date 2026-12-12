import type { ReactNode } from 'react';
import { BusinessPortalShell } from '@/components/shell/business-portal-shell';
import type { BreadcrumbItem } from '@/types';

/**
 * Owner/Admin portal (/app/{business}): full business operations for owners, admins and
 * managers, limited by each member's permissions on the server.
 */
export default function AppLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: ReactNode;
}) {
    return (
        <BusinessPortalShell
            expected="app"
            navLabel="Business"
            breadcrumbs={breadcrumbs}
        >
            {children}
        </BusinessPortalShell>
    );
}
