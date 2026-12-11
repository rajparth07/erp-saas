import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';

export default function PlatformDashboard() {
    return (
        <>
            <Head title="Platform" />
            <Heading
                title="Platform"
                description="Tenants, plans, subscriptions and integration health arrive with their milestones."
            />
        </>
    );
}
