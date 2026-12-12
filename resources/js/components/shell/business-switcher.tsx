import { Link } from '@inertiajs/react';
import { Building2, Check, ChevronsUpDown } from 'lucide-react';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Skeleton } from '@/components/ui/skeleton';
import { useSwitcherBusinesses } from '@/hooks/use-switcher-businesses';
import { PortalLabels } from '@/types/generated/enums';
import type { PortalKey } from '@/types';

/**
 * Top-bar business switcher: the businesses the user is an active member of, and in each one the
 * portals their membership allows. Nothing is loaded until it is opened.
 */
export function BusinessSwitcher({
    current,
}: {
    current: { slug: string; name: string; portal: PortalKey } | null;
}) {
    const { state, load } = useSwitcherBusinesses();

    return (
        <DropdownMenu onOpenChange={(open) => open && load()}>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    className="h-9 max-w-[16rem] gap-2 px-2"
                    data-test="business-switcher"
                >
                    <Building2 aria-hidden className="size-4" />
                    <span className="grid min-w-0 text-left leading-tight">
                        <span className="truncate text-sm font-medium">
                            {current?.name ?? 'Choose a business'}
                        </span>
                        {current && (
                            <span className="truncate text-[11px] text-muted-foreground">
                                {PortalLabels[current.portal]}
                            </span>
                        )}
                    </span>
                    <ChevronsUpDown
                        aria-hidden
                        className="size-3.5 opacity-60"
                    />
                    <span className="sr-only">Switch business or portal</span>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="w-72">
                <DropdownMenuLabel className="text-xs text-muted-foreground">
                    Your businesses
                </DropdownMenuLabel>
                {(state.status === 'idle' || state.status === 'loading') && (
                    <div className="space-y-2 p-2" aria-busy="true">
                        <Skeleton className="h-5 w-3/4" />
                        <Skeleton className="h-5 w-1/2" />
                    </div>
                )}
                {state.status === 'error' && (
                    <div className="space-y-2 p-2 text-sm">
                        <p className="text-muted-foreground">
                            Your businesses couldn't be loaded.
                        </p>
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={(event) => {
                                event.preventDefault();
                                load(true);
                            }}
                        >
                            Try again
                        </Button>
                    </div>
                )}
                {state.status === 'ready' && state.businesses.length === 0 && (
                    <p className="p-2 text-sm text-muted-foreground">
                        You aren't an active member of any business.
                    </p>
                )}
                {state.status === 'ready' &&
                    state.businesses.map((business) => (
                        <DropdownMenuGroup key={business.slug}>
                            <div className="flex items-center gap-2 px-2 pt-2 pb-1 text-sm font-medium">
                                <span className="truncate">
                                    {business.name}
                                </span>
                                {business.status !== 'active' && (
                                    <StatusBadge
                                        enum="TenantStatus"
                                        value={business.status}
                                    />
                                )}
                            </div>
                            {business.portals.map((portal) => {
                                const isCurrent =
                                    current?.slug === business.slug &&
                                    current.portal === portal.key;

                                return (
                                    <DropdownMenuItem key={portal.key} asChild>
                                        <Link
                                            href={portal.url}
                                            className="pl-4"
                                            aria-current={
                                                isCurrent ? 'page' : undefined
                                            }
                                        >
                                            <span className="flex-1">
                                                {portal.label}
                                            </span>
                                            {isCurrent && (
                                                <Check
                                                    aria-hidden
                                                    className="size-4"
                                                />
                                            )}
                                        </Link>
                                    </DropdownMenuItem>
                                );
                            })}
                        </DropdownMenuGroup>
                    ))}
                <DropdownMenuSeparator />
                <DropdownMenuItem asChild>
                    <Link href="/businesses?choose=1">All businesses</Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
