import { Link, router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';

export type SortDirection = 'asc' | 'desc';

export type Column<Row> = {
    /** Stable id of the column. */
    key: string;
    header: string;
    cell: (row: Row) => ReactNode;
    /** The server's sort key; the column header becomes a sort link. */
    sortKey?: string;
    align?: 'left' | 'right';
    className?: string;
    /** Left out of the card view on small screens. */
    hideOnMobile?: boolean;
};

export type TablePagination = {
    previous: string | null;
    next: string | null;
    previousLabel?: string;
    nextLabel?: string;
};

/**
 * A server-driven table: the server sorts, filters and pages; this component only shows the rows
 * and sends the user's choices back as query parameters (sort, direction). Below the md
 * breakpoint each row becomes a card.
 */
export function DataTable<Row>({
    columns,
    rows,
    rowKey,
    caption,
    sort,
    pagination,
    empty,
    loading = false,
}: {
    columns: Column<Row>[];
    rows: Row[];
    rowKey: (row: Row) => string | number;
    /** Describes the table for screen readers. */
    caption: string;
    sort?: { key: string | null; direction: SortDirection } | null;
    pagination?: TablePagination;
    empty: ReactNode;
    loading?: boolean;
}) {
    const changeSort = (key: string) => {
        const direction: SortDirection =
            sort?.key === key && sort.direction === 'asc' ? 'desc' : 'asc';
        const params = new URLSearchParams(window.location.search);
        params.set('sort', key);
        params.set('direction', direction);
        params.delete('cursor');
        params.delete('page');

        router.get(
            `${window.location.pathname}?${params.toString()}`,
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    if (loading) {
        return (
            <div
                className="space-y-2 rounded-xl border p-4"
                aria-busy="true"
                aria-label={`${caption}: loading`}
            >
                {Array.from({ length: 5 }, (_, i) => (
                    <Skeleton key={i} className="h-8 w-full" />
                ))}
            </div>
        );
    }

    if (rows.length === 0) {
        return <>{empty}</>;
    }

    return (
        <div className="space-y-4">
            <div className="hidden overflow-x-auto rounded-xl border md:block">
                <table className="w-full text-sm">
                    <caption className="sr-only">{caption}</caption>
                    <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                        <tr>
                            {columns.map((column) => (
                                <th
                                    key={column.key}
                                    scope="col"
                                    aria-sort={
                                        column.sortKey &&
                                        sort?.key === column.sortKey
                                            ? sort.direction === 'asc'
                                                ? 'ascending'
                                                : 'descending'
                                            : undefined
                                    }
                                    className={cn(
                                        'px-4 py-2.5 font-medium',
                                        column.align === 'right' &&
                                            'text-right',
                                        column.className,
                                    )}
                                >
                                    {column.sortKey ? (
                                        <SortButton
                                            label={column.header}
                                            active={
                                                sort?.key === column.sortKey
                                            }
                                            direction={sort?.direction}
                                            onClick={() =>
                                                changeSort(
                                                    column.sortKey as string,
                                                )
                                            }
                                        />
                                    ) : (
                                        column.header
                                    )}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {rows.map((row) => (
                            <tr
                                key={rowKey(row)}
                                className="align-top transition-colors hover:bg-muted/30"
                            >
                                {columns.map((column) => (
                                    <td
                                        key={column.key}
                                        className={cn(
                                            'px-4 py-3',
                                            column.align === 'right' &&
                                                'text-right tabular-nums',
                                            column.className,
                                        )}
                                    >
                                        {column.cell(row)}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <ul className="space-y-3 md:hidden" aria-label={caption}>
                {rows.map((row) => (
                    <li
                        key={rowKey(row)}
                        className="rounded-xl border bg-card p-4 text-sm"
                    >
                        <dl className="grid grid-cols-[minmax(6rem,auto)_1fr] gap-x-3 gap-y-2">
                            {columns
                                .filter((column) => !column.hideOnMobile)
                                .map((column) => (
                                    <div key={column.key} className="contents">
                                        <dt className="text-xs text-muted-foreground">
                                            {column.header}
                                        </dt>
                                        <dd className="min-w-0 break-words">
                                            {column.cell(row)}
                                        </dd>
                                    </div>
                                ))}
                        </dl>
                    </li>
                ))}
            </ul>

            {pagination && (pagination.previous || pagination.next) && (
                <nav
                    aria-label={`${caption} pages`}
                    className="flex justify-between gap-2"
                >
                    <PageLink
                        href={pagination.previous}
                        label={pagination.previousLabel ?? 'Previous'}
                    />
                    <PageLink
                        href={pagination.next}
                        label={pagination.nextLabel ?? 'Next'}
                    />
                </nav>
            )}
        </div>
    );
}

function SortButton({
    label,
    active,
    direction,
    onClick,
}: {
    label: string;
    active: boolean;
    direction?: SortDirection;
    onClick: () => void;
}) {
    const Icon = !active
        ? ArrowUpDown
        : direction === 'asc'
          ? ArrowUp
          : ArrowDown;

    return (
        <button
            type="button"
            onClick={onClick}
            className="-mx-1 inline-flex items-center gap-1 rounded px-1 hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            {label}
            <Icon aria-hidden className="size-3.5" />
            <span className="sr-only">
                {active
                    ? `sorted ${direction === 'asc' ? 'ascending' : 'descending'}`
                    : 'sort'}
            </span>
        </button>
    );
}

function PageLink({ href, label }: { href: string | null; label: string }) {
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
