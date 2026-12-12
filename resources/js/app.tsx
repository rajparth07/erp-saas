import '@fontsource-variable/inter';
import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AccountLayout from '@/layouts/account-layout';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import PlatformLayout from '@/layouts/platform-layout';
import PortalLayout from '@/layouts/portal-layout';
import SettingsLayout from '@/layouts/settings/layout';
import WarehouseLayout from '@/layouts/warehouse-layout';

const appName = import.meta.env.VITE_APP_NAME || 'ERP';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
                return null;
            case name.startsWith('auth/'):
            case name.startsWith('invitations/'):
            case name === 'platform/login':
            case name === 'platform/two-factor':
                return AuthLayout;
            // Each interface has its own layout, chosen by the page's folder (system
            // architecture §5.4, §11.1).
            case name.startsWith('platform/'):
                return PlatformLayout;
            case name.startsWith('app/'):
                return AppLayout;
            case name.startsWith('portal/'):
                return PortalLayout;
            case name.startsWith('warehouse/'):
                return WarehouseLayout;
            case name.startsWith('settings/'):
                return [AccountLayout, SettingsLayout];
            default:
                return AccountLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
