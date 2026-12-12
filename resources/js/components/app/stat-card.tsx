import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';

const numberFormat = new Intl.NumberFormat();

/**
 * One headline figure. The value always comes from the server (live queries); never pass a
 * hard-coded number. With href, the whole card links to the page behind the figure.
 */
export function StatCard({
    label,
    value,
    hint,
    icon: Icon,
    href,
    loading = false,
}: {
    label: string;
    value: number | string | null;
    hint?: string;
    icon?: LucideIcon;
    href?: string;
    loading?: boolean;
}) {
    const body = (
        <>
            <div className="flex items-center justify-between gap-2">
                <p className="text-sm font-medium text-muted-foreground">
                    {label}
                </p>
                {Icon && (
                    <Icon
                        aria-hidden
                        className="size-4 text-muted-foreground"
                    />
                )}
            </div>
            {loading ? (
                <Skeleton className="mt-3 h-8 w-20" />
            ) : (
                <p className="mt-2 text-3xl font-semibold tracking-tight tabular-nums">
                    {typeof value === 'number'
                        ? numberFormat.format(value)
                        : (value ?? '—')}
                </p>
            )}
            {hint && (
                <p className="mt-1 text-xs text-muted-foreground">{hint}</p>
            )}
        </>
    );

    const className = cn(
        'block rounded-xl border bg-card p-5 text-card-foreground shadow-xs',
        href &&
            'transition-colors hover:bg-accent/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
    );

    return href ? (
        <Link href={href} className={className} prefetch>
            {body}
        </Link>
    ) : (
        <div className={className}>{body}</div>
    );
}

export function StatGrid({ children }: { children: React.ReactNode }) {
    return (
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            {children}
        </div>
    );
}
