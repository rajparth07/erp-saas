import { Head } from '@inertiajs/react';
import { PortalHome } from '@/components/portal/portal-home';

export default function Dashboard() {
    return (
        <>
            <Head title="Dashboard" />
            <PortalHome
                title="Dashboard"
                description="Warehouse/Dispatch portal"
            />
        </>
    );
}
