import { AlertTriangle } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/**
 * Shown when something couldn't be loaded. Offers a retry when there is one.
 */
export function ErrorState({
    title = 'Something went wrong',
    description = 'This could not be loaded. Try again in a moment.',
    onRetry,
    className,
}: {
    title?: string;
    description?: ReactNode;
    onRetry?: () => void;
    className?: string;
}) {
    return (
        <div
            role="alert"
            className={cn(
                'flex flex-col items-center justify-center gap-3 rounded-xl border border-destructive/30 px-6 py-10 text-center',
                className,
            )}
        >
            <AlertTriangle aria-hidden className="size-6 text-destructive" />
            <div className="max-w-md space-y-1">
                <p className="font-medium">{title}</p>
                <p className="text-sm text-muted-foreground">{description}</p>
            </div>
            {onRetry && (
                <Button variant="outline" size="sm" onClick={onRetry}>
                    Try again
                </Button>
            )}
        </div>
    );
}
