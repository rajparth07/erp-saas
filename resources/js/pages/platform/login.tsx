import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export default function PlatformLogin() {
    return (
        <>
            <Head title="Platform sign in" />
            <Form
                action="/platform/login"
                method="post"
                resetOnError={['password']}
                className="flex flex-col gap-6"
            >
                {({ errors, processing }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="email">Email address</Label>
                            <Input
                                id="email"
                                name="email"
                                type="email"
                                required
                                autoFocus
                                autoComplete="username"
                            />
                            <InputError message={errors.email} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="password">Password</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                autoComplete="current-password"
                            />
                            <InputError message={errors.password} />
                        </div>
                        <Button className="w-full" disabled={processing}>
                            Continue
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

PlatformLogin.layout = {
    title: 'Platform admin',
    description: 'Sign in to the internal platform interface',
};
