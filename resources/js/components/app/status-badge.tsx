import { cn } from '@/lib/utils';
import { badgeEnums } from '@/types/generated/enums';
import type { BadgeEnum, BadgeTone } from '@/types/generated/enums';

const toneClasses: Record<BadgeTone, string> = {
    neutral: 'bg-tone-neutral text-tone-neutral-foreground',
    info: 'bg-tone-info text-tone-info-foreground',
    success: 'bg-tone-success text-tone-success-foreground',
    warning: 'bg-tone-warning text-tone-warning-foreground',
    danger: 'bg-tone-danger text-tone-danger-foreground',
};

/**
 * A status shown the same way everywhere. Labels and colours come only from the PHP enum (through
 * the generated file), so they can't drift between the back end and the front end. An unknown
 * value is shown as-is in the neutral colour.
 */
export function StatusBadge<E extends BadgeEnum>({
    enum: name,
    value,
    className,
}: {
    enum: E;
    value: keyof (typeof badgeEnums)[E]['labels'] | string;
    className?: string;
}) {
    const { labels, tones } = badgeEnums[name] as {
        labels: Record<string, string>;
        tones: Record<string, BadgeTone>;
    };
    const key = String(value);
    const tone = tones[key] ?? 'neutral';

    return (
        <span
            data-tone={tone}
            className={cn(
                'inline-flex shrink-0 items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                toneClasses[tone],
                className,
            )}
        >
            <span
                aria-hidden
                className="size-1.5 rounded-full bg-current opacity-70"
            />
            {labels[key] ?? key}
        </span>
    );
}
