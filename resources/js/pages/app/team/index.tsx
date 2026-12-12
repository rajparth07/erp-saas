import { Form, Head, router, usePage } from '@inertiajs/react';
import { MailPlus } from 'lucide-react';
import { useState } from 'react';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { EmptyState } from '@/components/app/empty-state';
import { PageBody, PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PortalLabels } from '@/types/generated/enums';
import type { MembershipStatus, Portal } from '@/types/generated/enums';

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
    status: MembershipStatus;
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
    const [confirming, setConfirming] = useState(false);
    const [processing, setProcessing] = useState(false);

    const suspend = () =>
        router.post(
            `${base}/team/members/${member.id}/suspend`,
            {},
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => {
                    setProcessing(false);
                    setConfirming(false);
                },
            },
        );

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
                    <p className="mt-1 text-xs text-muted-foreground">
                        {member.portal_access
                            .map((p) => PortalLabels[p as Portal] ?? p)
                            .join(' · ')}
                    </p>
                </div>
                <Badge variant="secondary">
                    {member.role?.label ?? 'No role'}
                </Badge>
                <StatusBadge enum="MembershipStatus" value={member.status} />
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
                                onClick={() => setConfirming(true)}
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
            <ConfirmDialog
                open={confirming}
                onOpenChange={setConfirming}
                title={`Suspend ${member.name ?? member.email ?? 'this member'}?`}
                description="They will be signed out of this business and can't use any of its portals until reactivated. Their history is kept."
                confirmLabel="Suspend"
                destructive
                processing={processing}
                onConfirm={suspend}
            />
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

function InvitationRow({
    invitation,
    canRevoke,
    base,
}: {
    invitation: Invitation;
    canRevoke: boolean;
    base: string;
}) {
    const [confirming, setConfirming] = useState(false);
    const [processing, setProcessing] = useState(false);

    return (
        <li className="flex flex-wrap items-center gap-3 p-4">
            <div className="min-w-0 flex-1">
                <p className="truncate font-medium">{invitation.email}</p>
                <p className="text-sm text-muted-foreground">
                    {invitation.role} · expires{' '}
                    {new Date(invitation.expires_at).toLocaleDateString()}
                </p>
            </div>
            <StatusBadge enum="MembershipStatus" value="invited" />
            {canRevoke && (
                <>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => setConfirming(true)}
                    >
                        Revoke
                    </Button>
                    <ConfirmDialog
                        open={confirming}
                        onOpenChange={setConfirming}
                        title={`Revoke the invitation to ${invitation.email}?`}
                        description="The invitation link stops working. You can invite them again later."
                        confirmLabel="Revoke invitation"
                        destructive
                        processing={processing}
                        onConfirm={() =>
                            router.delete(
                                `${base}/team/invitations/${invitation.id}`,
                                {
                                    preserveScroll: true,
                                    onStart: () => setProcessing(true),
                                    onFinish: () => {
                                        setProcessing(false);
                                        setConfirming(false);
                                    },
                                },
                            )
                        }
                    />
                </>
            )}
        </li>
    );
}

export default function Team(props: Props) {
    const { portal } = usePage().props;
    const base = `/app/${portal?.business.slug ?? ''}`;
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
            <PageBody>
                <PageHeader
                    title="Team"
                    description="Who can use this business, with which role and in which portals."
                />

                {props.can.invite && (
                    <section className="max-w-md rounded-xl border bg-card p-5">
                        <h2 className="mb-4 flex items-center gap-2 font-medium">
                            <MailPlus aria-hidden className="size-4" />
                            Invite someone
                        </h2>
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

                <section>
                    <h2 className="mb-2 font-medium">Pending invitations</h2>
                    {props.invitations.length === 0 ? (
                        <EmptyState
                            icon={MailPlus}
                            title="No pending invitations"
                            description={
                                props.can.invite
                                    ? 'Invite someone with the form above.'
                                    : undefined
                            }
                        />
                    ) : (
                        <ul className="divide-y rounded-xl border">
                            {props.invitations.map((invitation) => (
                                <InvitationRow
                                    key={invitation.id}
                                    invitation={invitation}
                                    canRevoke={props.can.invite}
                                    base={base}
                                />
                            ))}
                        </ul>
                    )}
                </section>
            </PageBody>
        </>
    );
}
