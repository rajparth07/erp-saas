import { usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import type { PortalProps } from '@/types';

/**
 * Home page of a portal. Shows no figures: each module adds its own live widgets when it lands,
 * and dashboard numbers are never hard-coded.
 */
export function PortalHome({
    title,
    description,
}: {
    title: string;
    description: string;
}) {
    const { portal } = usePage<{ portal: PortalProps }>().props;

    return (
        <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
            <Heading
                title={title}
                description={
                    portal
                        ? `${portal.business.name} · ${description}`
                        : description
                }
            />
            <div className="rounded-xl border border-dashed border-sidebar-border/70 p-8 text-sm text-muted-foreground dark:border-sidebar-border">
                Nothing to show yet. Live figures appear here as the modules for
                this portal are added.
            </div>
        </div>
    );
}
