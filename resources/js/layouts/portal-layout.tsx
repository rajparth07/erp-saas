import type { ReactNode } from 'react';
import { BusinessPortalShell } from '@/components/shell/business-portal-shell';
import type { BreadcrumbItem } from '@/types';

/**
 * Manufacturer portal (/portal/{business}): only the manufacturer's own batches, stage updates
 * and QC submissions. Never customer, financial or payment data.
 */
export default function PortalLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: ReactNode;
}) {
    return (
        <BusinessPortalShell
            expected="manufacturer"
            navLabel="My work"
            breadcrumbs={breadcrumbs}
        >
            {children}
        </BusinessPortalShell>
    );
}
