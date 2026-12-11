import { Form, Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { PortalProps } from '@/types';

type RoleOption = {
    name: string;
    label: string;
    manufacturer_allowed: boolean;
    default_portals: string[];
};
type PortalOption = { value: string; label: string };
type Member = {
    id: number;
    name: string | null;
    email: string | null;
    status: 'active' | 'invited' | 'suspended';
    role: { name: string; label: string } | null;
    portal_access: string[];
    joined_at: string | null;
    is_self: boolean;
    manageable: boolean;
};
type Invitation = {
    id: number;
    email: string;
    role: string;
    portal_access: string[];
    expires_at: string;
};

type Props = {
    members: Member[];
    invitations: Invitation[];
    roles: RoleOption[];
    portals: PortalOption[];
    can: { invite: boolean; manage: boolean };
};

function AccessFields({
    roles,
    portals,
    role,
    access,
    onRole,
    onAccess,
    errors,
}: {
    roles: RoleOption[];
    portals: PortalOption[];
    role: string;
    access: string[];
    onRole: (role: string) => void;
    onAccess: (access: string[]) => void;
    errors: Record<string, string | undefined>;
}) {
    return (
        <>
            <div className="grid gap-2">
                <Label htmlFor="role">Role</Label>
                <select
                    id="role"
                    name="role"
                    value={role}
                    onChange={(e) => onRole(e.target.value)}
                    className="h-9 rounded-md border bg-transparent px-3 text-sm"
                >
                    {roles.map((r) => (
                        <option key={r.name} value={r.name}>
                            {r.label}
                        </option>
                    ))}
                </select>
                <InputError message={errors.role} />
            </div>
            <fieldset className="grid gap-2">
                <legend className="mb-1 text-sm font-medium">
                    Portal access
                </legend>
                {portals.map((p) => (
                    <label
                        key={p.value}
                        className="flex items-center gap-2 text-sm"
                    >
                        <Checkbox
                            checked={access.includes(p.value)}
                            onCheckedChange={(checked) =>
                                onAccess(
                                    checked
                                        ? [...access, p.value]
                                        : access.filter((v) => v !== p.value),
                                )
                            }
                        />
                        {p.label}
                    </label>
                ))}
                {access.map((value) => (
                    <input
                        key={value}
                        type="hidden"
                        name="portal_access[]"
                        value={value}
                    />
                ))}
                <InputError
                    message={errors.portal_access ?? errors['portal_access.0']}
                />
            </fieldset>
        </>
    );
}

function MemberRow({
    member,
    props,
    base,
}: {
    member: Member;
    props: Props;
    base: string;
}) {
    const [editing, setEditing] = useState(false);
    const [role, setRole] = useState(
        member.role?.name ?? props.roles[0]?.name ?? '',
    );
    const [access, setAccess] = useState(member.portal_access);

    return (
        <li className="p-4">
            <div className="flex flex-wrap items-center gap-3">
                <div className="min-w-0 flex-1">
                    <p className="truncate font-medium">
                        {member.name}{' '}
                        {member.is_self && (
                            <span className="text-xs text-muted-foreground">
                                (you)
                            </span>
                        )}
                    </p>
                    <p className="truncate text-sm text-muted-foreground">
                        {member.email}
                    </p>
                </div>
                <Badge variant="secondary">
                    {member.role?.label ?? 'No role'}
                </Badge>
                {member.status !== 'active' && (
                    <Badge variant="destructive">{member.status}</Badge>
                )}
                {member.manageable && (
                    <div className="flex gap-2">
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => setEditing(!editing)}
                        >
                            {editing ? 'Cancel' : 'Edit'}
                        </Button>
                        {member.status === 'active' ? (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    confirm(`Suspend ${member.email}?`) &&
                                    router.post(
                                        `${base}/team/members/${member.id}/suspend`,
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Suspend
                            </Button>
                        ) : (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        `${base}/team/members/${member.id}/reactivate`,
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Reactivate
                            </Button>
                        )}
                    </div>
                )}
            </div>
            {editing && (
                <Form
                    action={`${base}/team/members/${member.id}`}
                    method="put"
                    options={{ preserveScroll: true }}
                    onSuccess={() => setEditing(false)}
                    className="mt-4 grid max-w-md gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <AccessFields
                                roles={props.roles}
                                portals={props.portals}
                                role={role}
                                access={access}
                                onRole={setRole}
                                onAccess={setAccess}
                                errors={errors}
                            />
                            <Button
                                disabled={processing}
                                className="justify-self-start"
                            >
                                Save changes
                            </Button>
                        </>
                    )}
                </Form>
            )}
        </li>
    );
}

export default function Team(props: Props) {
    const { portal } = usePage<{ portal: PortalProps }>().props;
    const base = `/app/${portal?.business.slug}`;
    const firstRole =
        props.roles.find((r) => r.name !== 'business_owner') ?? props.roles[0];
    const [role, setRole] = useState(firstRole?.name ?? '');
    const [access, setAccess] = useState<string[]>(
        firstRole?.default_portals ?? ['app'],
    );

    const chooseRole = (name: string) => {
        setRole(name);
        setAccess(
            props.roles.find((r) => r.name === name)?.default_portals ?? [
                'app',
            ],
        );
    };

    return (
        <>
            <Head title="Team" />
            <div className="flex flex-1 flex-col gap-8 p-4 md:p-6">
                <Heading
                    title="Team"
                    description="Who can use this business, with which role and in which portals"
                />

                {props.can.invite && (
                    <section className="max-w-md rounded-xl border p-4">
                        <h2 className="mb-4 font-medium">Invite someone</h2>
                        <Form
                            action={`${base}/team/invitations`}
                            method="post"
                            options={{ preserveScroll: true }}
                            resetOnSuccess={['email']}
                            className="grid gap-4"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="email">
                                            Email address
                                        </Label>
                                        <Input
                                            id="email"
                                            name="email"
                                            type="email"
                                            required
                                        />
                                        <InputError message={errors.email} />
                                    </div>
                                    <AccessFields
                                        roles={props.roles}
                                        portals={props.portals}
                                        role={role}
                                        access={access}
                                        onRole={chooseRole}
                                        onAccess={setAccess}
                                        errors={errors}
                                    />
                                    <Button
                                        disabled={processing}
                                        className="justify-self-start"
                                    >
                                        Send invitation
                                    </Button>
                                </>
                            )}
                        </Form>
                    </section>
                )}

                <section>
                    <h2 className="mb-2 font-medium">Members</h2>
                    <ul className="divide-y rounded-xl border">
                        {props.members.map((member) => (
                            <MemberRow
                                key={member.id}
                                member={member}
                                props={props}
                                base={base}
                            />
                        ))}
                    </ul>
                </section>

                {props.invitations.length > 0 && (
                    <section>
                        <h2 className="mb-2 font-medium">
                            Pending invitations
                        </h2>
                        <ul className="divide-y rounded-xl border">
                            {props.invitations.map((invitation) => (
                                <li
                                    key={invitation.id}
                                    className="flex flex-wrap items-center gap-3 p-4"
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate font-medium">
                                            {invitation.email}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {invitation.role} · expires{' '}
                                            {new Date(
                                                invitation.expires_at,
                                            ).toLocaleDateString()}
                                        </p>
                                    </div>
                                    {props.can.invite && (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.delete(
                                                    `${base}/team/invitations/${invitation.id}`,
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            Revoke
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}
