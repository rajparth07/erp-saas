import type { ReactNode } from 'react';
import { BusinessPortalShell } from '@/components/shell/business-portal-shell';
import type { BreadcrumbItem } from '@/types';

/**
 * Warehouse/Dispatch portal (/warehouse/{business}): receiving, picking, packing and dispatch
 * for the user's warehouses. Larger touch targets for tablets and scanners. No customer payment
 * or financial data.
 */
export default function WarehouseLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: ReactNode;
}) {
    return (
        <BusinessPortalShell
            expected="warehouse"
            navLabel="Warehouse"
            breadcrumbs={breadcrumbs}
            touch
        >
            {children}
        </BusinessPortalShell>
    );
}
