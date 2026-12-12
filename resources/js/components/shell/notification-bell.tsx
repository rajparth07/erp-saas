import { Link } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/**
 * Bell in the top bar of the business portals: the user's unread notifications in this business
 * (shared with every page), linking to the notification list.
 */
export function NotificationBell({
    href,
    unread,
}: {
    href: string;
    unread: number;
}) {
    const label =
        unread === 0
            ? 'Notifications, none unread'
            : `Notifications, ${unread} unread`;

    return (
        <Button
            variant="ghost"
            size="icon"
            className="relative"
            asChild
            title="Notifications"
        >
            <Link href={href} aria-label={label} data-test="notification-bell">
                <Bell aria-hidden className="size-5" />
                {unread > 0 && (
                    <span
                        aria-hidden
                        className={cn(
                            'absolute -top-0.5 -right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-primary px-1 text-[10px] leading-none font-semibold text-primary-foreground tabular-nums',
                        )}
                    >
                        {unread > 99 ? '99+' : unread}
                    </span>
                )}
            </Link>
        </Button>
    );
}
