import type { Auth } from '@/types/auth';
import type { PlatformProps, PortalProps } from '@/types/portal';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            portal: PortalProps;
            platform: PlatformProps;
            [key: string]: unknown;
        };
    }
}
