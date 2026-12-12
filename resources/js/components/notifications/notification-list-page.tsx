import { Head, Link, router, usePage } from '@inertiajs/react';
import { Bell, CheckCheck } from 'lucide-react';
import { EmptyState } from '@/components/app/empty-state';
import { FilterBar } from '@/components/app/filter-bar';
import { PageBody, PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

export type NotificationRow = {
    id: string;
    title: string;
    body: string | null;
    has_link: boolean;
    read: boolean;
    created_at: string | null;
};

export type NotificationListProps = {
    notifications: NotificationRow[];
    next: string | null;
    previous: string | null;
    filters: { unread: boolean };
};

/**
 * The user's notifications in the current business; the same page in each business portal.
 * Opening one marks it read and, when it has a link inside this business, goes there (the server
 * checks the link).
 */
export function NotificationListPage({
    notifications,
    next,
    previous,
    filters,
}: NotificationListProps) {
    const { portal } = usePage().props;
    const prefix = {
        app: 'app',
        manufacturer: 'portal',
        warehouse: 'warehouse',
    }[portal?.key ?? 'app'];
    const base = `/${prefix}/${portal?.business.slug ?? ''}/notifications`;
    const unread = portal?.notifications.unread ?? 0;

    const open = (row: NotificationRow) =>
        router.post(
            `${base}/${row.id}/read${row.has_link ? '?open=1' : ''}`,
            {},
            { preserveScroll: true },
        );

    return (
        <>
            <Head title="Notifications" />
            <PageBody>
                <PageHeader
                    title="Notifications"
                    description="Updates for you in this business, newest first."
                    actions={
                        unread > 0 && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    router.post(
                                        `${base}/read-all`,
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <CheckCheck aria-hidden />
                                Mark all as read
                            </Button>
                        )
                    }
                />
                <FilterBar active={filters.unread} clearHref={base}>
                    <Button
                        size="sm"
                        variant={filters.unread ? 'ghost' : 'secondary'}
                        asChild
                    >
                        <Link href={base} preserveScroll>
                            All
                        </Link>
                    </Button>
                    <Button
                        size="sm"
                        variant={filters.unread ? 'secondary' : 'ghost'}
                        asChild
                    >
                        <Link href={`${base}?unread=1`} preserveScroll>
                            Unread
                            {unread > 0 && (
                                <span className="tabular-nums">({unread})</span>
                            )}
                        </Link>
                    </Button>
                </FilterBar>

                {notifications.length === 0 ? (
                    <EmptyState
                        icon={Bell}
                        title={
                            filters.unread
                                ? 'No unread notifications'
                                : 'No notifications yet'
                        }
                        description="Updates about your work in this business will appear here."
                    />
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {notifications.map((row) => (
                            <li key={row.id}>
                                <button
                                    type="button"
                                    onClick={() => open(row)}
                                    className={cn(
                                        'flex w-full items-start gap-3 p-4 text-left transition-colors hover:bg-muted/40 focus-visible:bg-muted/40 focus-visible:outline-none',
                                        !row.read && 'bg-primary/5',
                                    )}
                                >
                                    <span
                                        aria-hidden
                                        className={cn(
                                            'mt-1.5 size-2 shrink-0 rounded-full',
                                            row.read
                                                ? 'bg-transparent'
                                                : 'bg-primary',
                                        )}
                                    />
                                    <span className="min-w-0 flex-1">
                                        <span
                                            className={cn(
                                                'block text-sm',
                                                !row.read && 'font-medium',
                                            )}
                                        >
                                            {row.title}
                                            {!row.read && (
                                                <span className="sr-only">
                                                    {' '}
                                                    (unread)
                                                </span>
                                            )}
                                        </span>
                                        {row.body && (
                                            <span className="mt-0.5 block text-sm text-muted-foreground">
                                                {row.body}
                                            </span>
                                        )}
                                    </span>
                                    {row.created_at && (
                                        <time
                                            dateTime={row.created_at}
                                            className="shrink-0 text-xs text-muted-foreground"
                                        >
                                            {new Date(
                                                row.created_at,
                                            ).toLocaleString()}
                                        </time>
                                    )}
                                </button>
                            </li>
                        ))}
                    </ul>
                )}

                {(previous || next) && (
                    <nav
                        aria-label="Notification pages"
                        className="flex justify-between"
                    >
                        <PagerLink href={previous} label="Newer" />
                        <PagerLink href={next} label="Older" />
                    </nav>
                )}
            </PageBody>
        </>
    );
}

function PagerLink({ href, label }: { href: string | null; label: string }) {
    return href ? (
        <Button variant="outline" size="sm" asChild>
            <Link href={href} preserveScroll>
                {label}
            </Link>
        </Button>
    ) : (
        <Button variant="outline" size="sm" disabled>
            {label}
        </Button>
    );
}
