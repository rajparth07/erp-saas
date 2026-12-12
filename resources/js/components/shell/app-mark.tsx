import { usePage } from '@inertiajs/react';
import { cn } from '@/lib/utils';

/**
 * Temporary brand mark: the first letter of the application name (config app.name) on the accent
 * colour. Replaced when the final product name and logo are supplied.
 */
export function AppMarkIcon({ className }: { className?: string }) {
    const { name } = usePage().props;
    const initial = (name.trim().charAt(0) || '·').toUpperCase();

    return (
        <span
            aria-hidden
            className={cn(
                'flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary text-sm font-semibold text-primary-foreground',
                className,
            )}
        >
            {initial}
        </span>
    );
}

export function AppMark({ subtitle }: { subtitle?: string }) {
    const { name } = usePage().props;

    return (
        <>
            <AppMarkIcon />
            <span className="grid min-w-0 flex-1 text-left leading-tight">
                <span className="truncate text-sm font-semibold">{name}</span>
                {subtitle && (
                    <span className="truncate text-xs text-muted-foreground">
                        {subtitle}
                    </span>
                )}
            </span>
        </>
    );
}
