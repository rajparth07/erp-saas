import { Head, Link, router, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { PortalProps } from '@/types';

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
        <dl className="mt-2 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-xs">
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
    const { portal } = usePage<{ portal: PortalProps }>().props;
    const base = `/app/${portal?.business.slug}/activity`;

    const filter = (value: string) =>
        router.get(base, value === ALL ? {} : { event: value }, {
            preserveState: true,
            replace: true,
        });

    return (
        <>
            <Head title="Activity" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <Heading
                        title="Activity"
                        description="Who changed what in this business, newest first. Entries are kept permanently and can't be edited or removed."
                    />
                    <Select value={filters.event ?? ALL} onValueChange={filter}>
                        <SelectTrigger
                            className="w-64"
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
                </div>

                {entries.length === 0 ? (
                    <p className="rounded-xl border p-8 text-center text-sm text-muted-foreground">
                        No activity recorded yet.
                    </p>
                ) : (
                    <ol className="divide-y rounded-xl border">
                        {entries.map((entry) => (
                            <li key={entry.id} className="p-4">
                                <div className="flex flex-wrap items-baseline justify-between gap-2">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-medium">
                                            {entry.label}
                                        </span>
                                        <Badge
                                            variant="outline"
                                            className="font-mono text-[10px]"
                                        >
                                            {entry.event}
                                        </Badge>
                                    </div>
                                    <time
                                        dateTime={entry.created_at}
                                        className="text-xs text-muted-foreground"
                                    >
                                        {new Date(
                                            entry.created_at,
                                        ).toLocaleString()}
                                    </time>
                                </div>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {entry.actor}
                                    {entry.subject && <> · {entry.subject}</>}
                                    {entry.ip_address && (
                                        <> · {entry.ip_address}</>
                                    )}
                                </p>
                                <Changes entry={entry} />
                            </li>
                        ))}
                    </ol>
                )}

                {(previous || next) && (
                    <div className="flex justify-between">
                        <Button
                            variant="outline"
                            disabled={!previous}
                            asChild={!!previous}
                        >
                            {previous ? (
                                <Link href={previous} preserveScroll>
                                    Newer
                                </Link>
                            ) : (
                                <span>Newer</span>
                            )}
                        </Button>
                        <Button
                            variant="outline"
                            disabled={!next}
                            asChild={!!next}
                        >
                            {next ? (
                                <Link href={next} preserveScroll>
                                    Older
                                </Link>
                            ) : (
                                <span>Older</span>
                            )}
                        </Button>
                    </div>
                )}
            </div>
        </>
    );
}
