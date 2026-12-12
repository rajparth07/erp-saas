import { Head, Link, usePage } from '@inertiajs/react';
import { Activity, Bell, MailPlus, UserMinus, Users } from 'lucide-react';
import { EmptyState } from '@/components/app/empty-state';
import { PageBody, PageHeader } from '@/components/app/page-header';
import { StatCard, StatGrid } from '@/components/app/stat-card';
import { Button } from '@/components/ui/button';

type Props = {
    /** Shown only to members with team.view. */
    team: {
        active: number;
        suspended: number;
        pending_invitations: number;
    } | null;
    /** Shown only to members with audit.view. */
    activity:
        | { id: number; label: string; actor: string; created_at: string }[]
        | null;
};

export default function Dashboard({ team, activity }: Props) {
    const { portal } = usePage().props;
    const base = `/app/${portal?.business.slug ?? ''}`;

    return (
        <>
            <Head title="Dashboard" />
            <PageBody>
                <PageHeader
                    title="Dashboard"
                    description={portal?.business.name}
                />

                <StatGrid>
                    {team && (
                        <>
                            <StatCard
                                label="Active members"
                                value={team.active}
                                icon={Users}
                                href={`${base}/team`}
                            />
                            <StatCard
                                label="Pending invitations"
                                value={team.pending_invitations}
                                icon={MailPlus}
                                href={`${base}/team`}
                            />
                            <StatCard
                                label="Suspended members"
                                value={team.suspended}
                                icon={UserMinus}
                                href={`${base}/team`}
                            />
                        </>
                    )}
                    <StatCard
                        label="Unread notifications"
                        value={portal?.notifications.unread ?? 0}
                        icon={Bell}
                        href={`${base}/notifications`}
                    />
                </StatGrid>

                <div className="grid gap-6 lg:grid-cols-2">
                    {activity && (
                        <section className="rounded-xl border">
                            <div className="flex items-center justify-between border-b px-4 py-3">
                                <h2 className="font-medium">Recent activity</h2>
                                <Button variant="ghost" size="sm" asChild>
                                    <Link href={`${base}/activity`}>
                                        View all
                                    </Link>
                                </Button>
                            </div>
                            {activity.length === 0 ? (
                                <EmptyState
                                    icon={Activity}
                                    title="No activity yet"
                                    className="m-4 border-0"
                                />
                            ) : (
                                <ol className="divide-y">
                                    {activity.map((entry) => (
                                        <li
                                            key={entry.id}
                                            className="flex items-baseline justify-between gap-3 px-4 py-3 text-sm"
                                        >
                                            <span className="min-w-0">
                                                <span className="font-medium">
                                                    {entry.label}
                                                </span>
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    · {entry.actor}
                                                </span>
                                            </span>
                                            <time
                                                dateTime={entry.created_at}
                                                className="shrink-0 text-xs text-muted-foreground"
                                            >
                                                {new Date(
                                                    entry.created_at,
                                                ).toLocaleString()}
                                            </time>
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </section>
                    )}
                    <EmptyState
                        title="Operations figures come next"
                        description="Orders, production, inventory, shipping and payment figures appear here as those modules are added (Dashboard v1, milestone 3.9). Nothing here is estimated or hard-coded."
                    />
                </div>
            </PageBody>
        </>
    );
}
