import { Form, Head, usePage } from '@inertiajs/react';
import { PageBody, PageHeader } from '@/components/app/page-header';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

export default function SecuritySettings({
    requireTwoFactor,
}: {
    requireTwoFactor: boolean;
}) {
    const { portal } = usePage().props;

    return (
        <>
            <Head title="Security settings" />
            <PageBody>
                <PageHeader
                    title="Security"
                    description="Sign-in rules for everyone in this business."
                />
                <Form
                    action={`/app/${portal?.business.slug}/settings/security`}
                    method="put"
                    options={{ preserveScroll: true }}
                    className="max-w-2xl space-y-4"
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
            </PageBody>
        </>
    );
}
