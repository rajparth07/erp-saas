import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';

/**
 * The row of filters above a list. Filters are query parameters handled by the server; "Clear"
 * goes back to the unfiltered list.
 */
export function FilterBar({
    children,
    clearHref,
    active,
}: {
    children: ReactNode;
    /** Where "Clear" goes; shown only while a filter is active. */
    clearHref?: string;
    active?: boolean;
}) {
    return (
        <div
            role="search"
            className="flex flex-wrap items-center gap-2 rounded-xl border bg-muted/30 p-2"
        >
            {children}
            {active && clearHref && (
                <Button variant="ghost" size="sm" asChild>
                    <Link href={clearHref} preserveScroll>
                        Clear
                    </Link>
                </Button>
            )}
        </div>
    );
}
