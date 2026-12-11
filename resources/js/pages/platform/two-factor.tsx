import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export default function PlatformTwoFactor() {
    const [recovery, setRecovery] = useState(false);

    return (
        <>
            <Head title="Two-factor authentication" />
            <Form
                action="/platform/two-factor"
                method="post"
                resetOnError
                className="flex flex-col gap-6"
            >
                {({ errors, processing }) => (
                    <>
                        {recovery ? (
                            <div className="grid gap-2">
                                <Label htmlFor="recovery_code">
                                    Recovery code
                                </Label>
                                <Input
                                    id="recovery_code"
                                    name="recovery_code"
                                    autoComplete="one-time-code"
                                    required
                                    autoFocus
                                />
                            </div>
                        ) : (
                            <div className="grid gap-2">
                                <Label htmlFor="code">
                                    Authentication code
                                </Label>
                                <Input
                                    id="code"
                                    name="code"
                                    inputMode="numeric"
                                    autoComplete="one-time-code"
                                    maxLength={6}
                                    required
                                    autoFocus
                                />
                            </div>
                        )}
                        <InputError message={errors.code} />
                        <Button className="w-full" disabled={processing}>
                            Sign in
                        </Button>
                        <button
                            type="button"
                            className="text-sm text-muted-foreground underline-offset-4 hover:underline"
                            onClick={() => setRecovery(!recovery)}
                        >
                            {recovery
                                ? 'Use an authentication code'
                                : 'Use a recovery code'}
                        </button>
                    </>
                )}
            </Form>
        </>
    );
}

PlatformTwoFactor.layout = {
    title: 'Two-factor authentication',
    description: 'Enter the code from your authenticator app',
};
