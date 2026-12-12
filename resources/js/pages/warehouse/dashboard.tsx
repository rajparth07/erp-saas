import { Head, usePage } from '@inertiajs/react';
import { Bell, Warehouse } from 'lucide-react';
import { EmptyState } from '@/components/app/empty-state';
import { PageBody, PageHeader } from '@/components/app/page-header';
import { StatCard, StatGrid } from '@/components/app/stat-card';

/** Warehouse/Dispatch portal home: the user's warehouse work queues. */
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
                        href={`/warehouse/${portal?.business.slug ?? ''}/notifications`}
                    />
                </StatGrid>
                <EmptyState
                    icon={Warehouse}
                    title="Your warehouse queues appear here"
                    description="Goods to receive, returns to inspect, pick lists, packing and dispatch queues for your warehouses appear here once warehouses and shipping are added (milestones 3.8 and 4.2)."
                />
            </PageBody>
        </>
    );
}
