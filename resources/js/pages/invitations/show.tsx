import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Props = {
    state: 'invalid' | 'expired' | 'guest' | 'wrong_account' | 'ready';
    token: string | null;
    invitation: {
        business: string;
        email: string;
        role: string;
        expires_at: string;
        account_exists: boolean;
    } | null;
    signedInAs: string | null;
};

export default function InvitationShow({
    state,
    token,
    invitation,
    signedInAs,
}: Props) {
    return (
        <>
            <Head title="Invitation" />
            <div className="flex flex-col gap-6 text-sm">
                {(state === 'invalid' ||
                    state === 'expired' ||
                    !invitation) && (
                    <p className="text-center text-muted-foreground">
                        This invitation is no longer valid. Ask the business to
                        send you a new one.
                    </p>
                )}

                {invitation && state !== 'invalid' && state !== 'expired' && (
                    <p className="text-center">
                        You've been invited to join{' '}
                        <strong>{invitation.business}</strong> as{' '}
                        <strong>{invitation.role}</strong>.
                    </p>
                )}

                {state === 'ready' && (
                    <Form action={`/invitations/${token}/accept`} method="post">
                        {({ errors, processing }) => (
                            <>
                                <InputError message={errors.invitation} />
                                <Button
                                    className="w-full"
                                    disabled={processing}
                                >
                                    Accept invitation
                                </Button>
                            </>
                        )}
                    </Form>
                )}

                {state === 'wrong_account' && invitation && (
                    <p className="text-center text-muted-foreground">
                        This invitation is for {invitation.email}, but you're
                        signed in as {signedInAs}. Sign out and sign in with the
                        invited address.
                    </p>
                )}

                {state === 'guest' &&
                    invitation &&
                    invitation.account_exists && (
                        <Button asChild className="w-full">
                            <Link href="/login">
                                Sign in as {invitation.email} to accept
                            </Link>
                        </Button>
                    )}

                {state === 'guest' &&
                    invitation &&
                    !invitation.account_exists && (
                        <Form
                            action={`/invitations/${token}/register`}
                            method="post"
                            resetOnError={['password', 'password_confirmation']}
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
                                            value={invitation.email}
                                            disabled
                                            readOnly
                                        />
                                        <InputError
                                            message={
                                                errors.email ??
                                                errors.invitation
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="name">Your name</Label>
                                        <Input
                                            id="name"
                                            name="name"
                                            required
                                            autoComplete="name"
                                        />
                                        <InputError message={errors.name} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="password">
                                            Password
                                        </Label>
                                        <PasswordInput
                                            id="password"
                                            name="password"
                                            required
                                            autoComplete="new-password"
                                        />
                                        <InputError message={errors.password} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="password_confirmation">
                                            Confirm password
                                        </Label>
                                        <PasswordInput
                                            id="password_confirmation"
                                            name="password_confirmation"
                                            required
                                            autoComplete="new-password"
                                        />
                                    </div>
                                    <Button
                                        className="w-full"
                                        disabled={processing}
                                    >
                                        Create account and join
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
            </div>
        </>
    );
}

InvitationShow.layout = {
    title: 'Invitation',
    description: 'Join a business',
};
