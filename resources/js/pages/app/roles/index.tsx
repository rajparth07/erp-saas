import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';

type Permission = {
    name: string;
    label: string;
    group: string;
    staff_only: boolean;
};
type Role = { name: string; label: string; permissions: Permission[] };

export default function Roles({ roles }: { roles: Role[] }) {
    return (
        <>
            <Head title="Roles" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="Roles"
                    description="The default roles of this business and what each can do. Staff-only permissions can never be given to manufacturer members."
                />
                <div className="grid gap-4 lg:grid-cols-2">
                    {roles.map((role) => {
                        const groups = Object.entries(
                            role.permissions.reduce<
                                Record<string, Permission[]>
                            >((acc, p) => {
                                (acc[p.group] ??= []).push(p);
                                return acc;
                            }, {}),
                        );

                        return (
                            <section
                                key={role.name}
                                className="rounded-xl border p-4"
                            >
                                <h2 className="font-medium">{role.label}</h2>
                                <p className="mb-3 text-xs text-muted-foreground">
                                    {role.permissions.length} permissions
                                </p>
                                <div className="space-y-3">
                                    {groups.map(([group, permissions]) => (
                                        <div key={group}>
                                            <p className="mb-1 text-xs font-medium text-muted-foreground uppercase">
                                                {group}
                                            </p>
                                            <ul className="space-y-1 text-sm">
                                                {permissions.map((p) => (
                                                    <li
                                                        key={p.name}
                                                        className="flex items-center gap-2"
                                                    >
                                                        <span>{p.label}</span>
                                                        {p.staff_only && (
                                                            <Badge
                                                                variant="outline"
                                                                className="text-[10px]"
                                                            >
                                                                staff only
                                                            </Badge>
                                                        )}
                                                    </li>
                                                ))}
                                            </ul>
                                        </div>
                                    ))}
                                </div>
                            </section>
                        );
                    })}
                </div>
            </div>
        </>
    );
}
