import { Head, usePage } from '@inertiajs/react';
import { Bell, Factory } from 'lucide-react';
import { EmptyState } from '@/components/app/empty-state';
import { PageBody, PageHeader } from '@/components/app/page-header';
import { StatCard, StatGrid } from '@/components/app/stat-card';

/** Manufacturer portal home: only the manufacturer's own work. */
export default function Dashboard() {
    const { portal } = usePage().props;

    return (
        <>
            <Head title="Dashboard" />
            <PageBody>
                <PageHeader
                    title="Dashboard"
                    description={portal?.business.name}
                />
                <StatGrid>
                    <StatCard
                        label="Unread notifications"
                        value={portal?.notifications.unread ?? 0}
                        icon={Bell}
                        href={`/portal/${portal?.business.slug ?? ''}/notifications`}
                    />
                </StatGrid>
                <EmptyState
                    icon={Factory}
                    title="Your batches appear here"
                    description="Batches assigned to you, items due and delayed, and QC submissions appear here once manufacturers and production tracking are added (milestones 3.6 and 3.7)."
                />
            </PageBody>
        </>
    );
}
