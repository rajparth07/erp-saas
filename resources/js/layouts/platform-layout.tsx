import { Form, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLogo from '@/components/app-logo';
import { Button } from '@/components/ui/button';

/** Layout of the internal platform admin interface. Deliberately separate from the tenant portals. */
export default function PlatformLayout({ children }: { children: ReactNode }) {
    const { auth } = usePage<{
        auth: { user: { name: string; email: string } | null };
    }>().props;

    return (
        <div className="min-h-screen bg-muted/30">
            <header className="flex h-14 items-center justify-between border-b bg-background px-6">
                <div className="flex items-center gap-3">
                    <AppLogo />
                    <span className="rounded bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900 dark:bg-amber-900/40 dark:text-amber-200">
                        Platform admin
                    </span>
                </div>
                {auth.user && (
                    <div className="flex items-center gap-3 text-sm">
                        <span className="text-muted-foreground">
                            {auth.user.email}
                        </span>
                        <Form action="/platform/logout" method="post">
                            <Button variant="outline" size="sm">
                                Log out
                            </Button>
                        </Form>
                    </div>
                )}
            </header>
            <main className="p-6">{children}</main>
        </div>
    );
}
