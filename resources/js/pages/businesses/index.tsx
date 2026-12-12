import { Head, Link } from '@inertiajs/react';
import { Building2, ChevronRight } from 'lucide-react';
import { EmptyState } from '@/components/app/empty-state';
import { PageBody, PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import type { SwitcherBusiness } from '@/types';

/** Where a member of several businesses chooses one, and the portal to open in it. */
export default function Businesses({
    businesses,
}: {
    businesses: SwitcherBusiness[];
}) {
    return (
        <>
            <Head title="Businesses" />
            <PageBody>
                <PageHeader
                    title="Choose a business"
                    description="Businesses you're an active member of, and the portals you can open in each."
                />

                {businesses.length === 0 ? (
                    <EmptyState
                        icon={Building2}
                        title="No businesses yet"
                        description="You aren't an active member of any business. Ask a business owner to invite you, or check your email for an invitation."
                    />
                ) : (
                    <ul className="grid gap-4 md:grid-cols-2">
                        {businesses.map((business) => (
                            <li
                                key={business.slug}
                                className="rounded-xl border bg-card"
                            >
                                <div className="flex items-center gap-3 border-b p-4">
                                    <span className="flex size-9 items-center justify-center rounded-lg bg-muted">
                                        <Building2
                                            aria-hidden
                                            className="size-4 text-muted-foreground"
                                        />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate font-medium">
                                            {business.name}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            /{business.slug}
                                        </span>
                                    </span>
                                    {business.status !== 'active' && (
                                        <StatusBadge
                                            enum="TenantStatus"
                                            value={business.status}
                                        />
                                    )}
                                </div>
                                <ul className="divide-y">
                                    {business.portals.map((portal) => (
                                        <li key={portal.key}>
                                            <Link
                                                href={portal.url}
                                                className="flex items-center gap-3 px-4 py-3 text-sm transition-colors hover:bg-muted/50 focus-visible:bg-muted/50 focus-visible:outline-none"
                                            >
                                                <span className="flex-1">
                                                    {portal.label}
                                                </span>
                                                <ChevronRight
                                                    aria-hidden
                                                    className="size-4 text-muted-foreground"
                                                />
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </li>
                        ))}
                    </ul>
                )}
            </PageBody>
        </>
    );
}
