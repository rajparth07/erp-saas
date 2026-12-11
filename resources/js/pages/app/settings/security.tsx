import { Form, Head, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import type { PortalProps } from '@/types';

export default function SecuritySettings({
    requireTwoFactor,
}: {
    requireTwoFactor: boolean;
}) {
    const { portal } = usePage<{ portal: PortalProps }>().props;

    return (
        <>
            <Head title="Security settings" />
            <div className="flex max-w-2xl flex-1 flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="Security"
                    description="Sign-in rules for everyone in this business"
                />
                <Form
                    action={`/app/${portal?.business.slug}/settings/security`}
                    method="put"
                    options={{ preserveScroll: true }}
                    className="space-y-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="require_two_factor"
                                value="0"
                            />
                            <div className="flex items-start gap-3">
                                <Checkbox
                                    id="require_two_factor"
                                    name="require_two_factor"
                                    value="1"
                                    defaultChecked={requireTwoFactor}
                                />
                                <div className="grid gap-1">
                                    <Label htmlFor="require_two_factor">
                                        Require two-factor authentication
                                    </Label>
                                    <p className="text-sm text-muted-foreground">
                                        Members without it are asked to set it
                                        up before they can open this business.
                                        Turn it on for your own account first.
                                    </p>
                                    <InputError
                                        message={errors.require_two_factor}
                                    />
                                </div>
                            </div>
                            <Button disabled={processing}>Save</Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
