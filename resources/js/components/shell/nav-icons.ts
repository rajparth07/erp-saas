import {
    Activity,
    Bell,
    Building2,
    KeyRound,
    LayoutGrid,
    Settings,
    ShieldCheck,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

/** Icons of server-built navigation items, by key (app/Http/Support/Navigation.php). */
const icons: Record<string, LucideIcon> = {
    dashboard: LayoutGrid,
    team: Users,
    roles: KeyRound,
    settings: ShieldCheck,
    activity: Activity,
    notifications: Bell,
    businesses: Building2,
    account: Settings,
};

export function navIcon(key: string): LucideIcon {
    return icons[key] ?? LayoutGrid;
}
