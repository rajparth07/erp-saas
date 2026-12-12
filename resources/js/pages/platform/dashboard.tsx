import { Head } from '@inertiajs/react';
import { Building2, CreditCard, ShieldCheck } from 'lucide-react';
import { DataTable } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { PageBody, PageHeader } from '@/components/app/page-header';
import { StatCard, StatGrid } from '@/components/app/stat-card';
import { StatusBadge } from '@/components/app/status-badge';
import type { TenantStatus } from '@/types/generated/enums';

type Props = {
    businesses: {
        total: number;
        by_status: { status: TenantStatus; total: number }[];
    };
    platform_admins: number;
};

/** Platform admin overview: the SaaS platform itself, never a business's own data. */
export default function PlatformDashboard({
    businesses,
    platform_admins,
}: Props) {
    const count = (status: TenantStatus) =>
        businesses.by_status.find((row) => row.status === status)?.total ?? 0;

    return (
        <>
            <Head title="Platform overview" />
            <PageBody>
                <PageHeader
                    title="Platform overview"
                    description="Businesses on the platform and the people who run it."
                />
                <StatGrid>
                    <StatCard
                        label="Businesses"
                        value={businesses.total}
                        icon={Building2}
                    />
                    <StatCard
                        label="Active or on trial"
                        value={count('active') + count('trialing')}
                        icon={Building2}
                    />
                    <StatCard
                        label="Payment overdue or suspended"
                        value={count('past_due') + count('suspended')}
                        icon={CreditCard}
                    />
                    <StatCard
                        label="Platform admins"
                        value={platform_admins}
                        icon={ShieldCheck}
                    />
                </StatGrid>
                <section className="space-y-3">
                    <h2 className="font-medium">Businesses by status</h2>
                    <DataTable
                        caption="Businesses by status"
                        rows={businesses.by_status}
                        rowKey={(row) => row.status}
                        columns={[
                            {
                                key: 'status',
                                header: 'Status',
                                cell: (row) => (
                                    <StatusBadge
                                        enum="TenantStatus"
                                        value={row.status}
                                    />
                                ),
                            },
                            {
                                key: 'total',
                                header: 'Businesses',
                                align: 'right',
                                cell: (row) => row.total,
                            },
                        ]}
                        empty={<EmptyState title="No businesses yet" />}
                    />
                </section>
                <EmptyState
                    title="More platform tools are on the way"
                    description="Business management, integration health (milestone 2.6), plans and subscriptions (phase 5) are added with their milestones."
                />
            </PageBody>
        </>
    );
}
