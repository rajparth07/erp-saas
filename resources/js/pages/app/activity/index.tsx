import { Head, router, usePage } from '@inertiajs/react';
import { Activity as ActivityIcon } from 'lucide-react';
import { DataTable } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { FilterBar } from '@/components/app/filter-bar';
import { PageBody, PageHeader } from '@/components/app/page-header';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type Values = Record<string, unknown> | null;

type Entry = {
    id: number;
    event: string;
    label: string;
    actor: string;
    subject: string | null;
    old: Values;
    new: Values;
    metadata: Values;
    ip_address: string | null;
    request_id: string | null;
    created_at: string;
};

type Props = {
    entries: Entry[];
    next: string | null;
    previous: string | null;
    events: { value: string; label: string }[];
    filters: { event: string | null };
};

const ALL = '__all';

function show(value: unknown): string {
    if (value === null || value === undefined) {
        return '—';
    }

    if (Array.isArray(value)) {
        return value.map(show).join(', ');
    }

    if (typeof value === 'object') {
        return JSON.stringify(value);
    }

    return typeof value === 'string' ? value : JSON.stringify(value);
}

function Changes({ entry }: { entry: Entry }) {
    const keys = Array.from(
        new Set([
            ...Object.keys(entry.old ?? {}),
            ...Object.keys(entry.new ?? {}),
        ]),
    );
    const details = Object.entries(entry.metadata ?? {});

    if (keys.length === 0 && details.length === 0) {
        return null;
    }

    return (
        <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-xs">
            {keys.map((key) => (
                <div key={key} className="contents">
                    <dt className="text-muted-foreground">{key}</dt>
                    <dd className="break-all">
                        {entry.old && key in entry.old && (
                            <>
                                <span className="text-muted-foreground line-through">
                                    {show(entry.old[key])}
                                </span>{' '}
                                →{' '}
                            </>
                        )}
                        <span>{show(entry.new?.[key])}</span>
                    </dd>
                </div>
            ))}
            {details.map(([key, value]) => (
                <div key={`m-${key}`} className="contents">
                    <dt className="text-muted-foreground">{key}</dt>
                    <dd className="break-all">{show(value)}</dd>
                </div>
            ))}
        </dl>
    );
}

export default function Activity({
    entries,
    next,
    previous,
    events,
    filters,
}: Props) {
    const { portal } = usePage().props;
    const base = `/app/${portal?.business.slug ?? ''}/activity`;

    const filter = (value: string) =>
        router.get(base, value === ALL ? {} : { event: value }, {
            preserveState: true,
            replace: true,
        });

    return (
        <>
            <Head title="Activity" />
            <PageBody>
                <PageHeader
                    title="Activity"
                    description="Who changed what in this business, newest first. Entries are kept permanently and can't be edited or removed."
                />
                <FilterBar active={filters.event !== null} clearHref={base}>
                    <Select value={filters.event ?? ALL} onValueChange={filter}>
                        <SelectTrigger
                            className="w-64 bg-background"
                            aria-label="Filter by event"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>All events</SelectItem>
                            {events.map((event) => (
                                <SelectItem
                                    key={event.value}
                                    value={event.value}
                                >
                                    {event.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </FilterBar>
                <DataTable
                    caption="Activity"
                    rows={entries}
                    rowKey={(entry) => entry.id}
                    pagination={{
                        previous,
                        next,
                        previousLabel: 'Newer',
                        nextLabel: 'Older',
                    }}
                    empty={
                        <EmptyState
                            icon={ActivityIcon}
                            title={
                                filters.event
                                    ? 'No activity of this kind'
                                    : 'No activity recorded yet'
                            }
                        />
                    }
                    columns={[
                        {
                            key: 'when',
                            header: 'When',
                            className: 'whitespace-nowrap',
                            cell: (entry) => (
                                <time
                                    dateTime={entry.created_at}
                                    className="text-muted-foreground"
                                >
                                    {new Date(
                                        entry.created_at,
                                    ).toLocaleString()}
                                </time>
                            ),
                        },
                        {
                            key: 'event',
                            header: 'Event',
                            cell: (entry) => (
                                <span className="flex flex-col gap-1">
                                    <span className="font-medium">
                                        {entry.label}
                                    </span>
                                    <code className="text-[11px] text-muted-foreground">
                                        {entry.event}
                                    </code>
                                </span>
                            ),
                        },
                        {
                            key: 'actor',
                            header: 'By',
                            cell: (entry) => entry.actor,
                        },
                        {
                            key: 'subject',
                            header: 'Record',
                            cell: (entry) => entry.subject ?? '—',
                            hideOnMobile: true,
                        },
                        {
                            key: 'details',
                            header: 'Details',
                            className: 'max-w-md',
                            cell: (entry) => (
                                <>
                                    <Changes entry={entry} />
                                    {entry.ip_address && (
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            IP {entry.ip_address}
                                        </p>
                                    )}
                                </>
                            ),
                        },
                    ]}
                />
            </PageBody>
        </>
    );
}
