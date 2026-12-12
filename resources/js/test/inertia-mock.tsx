import type { AnchorHTMLAttributes, ReactNode } from 'react';
import { vi } from 'vite-plus/test';

/**
 * A stand-in for @inertiajs/react in component tests: Link renders a plain anchor, router calls
 * are spies, and usePage returns the props set with setPageProps.
 */
export const router = {
    get: vi.fn(),
    post: vi.fn(),
    visit: vi.fn(),
    delete: vi.fn(),
    flushAll: vi.fn(),
};

let pageProps: Record<string, unknown> = {};

export function setPageProps(props: Record<string, unknown>): void {
    pageProps = props;
}

export function Link({
    href,
    children,
    prefetch: _prefetch,
    preserveScroll: _preserveScroll,
    ...rest
}: AnchorHTMLAttributes<HTMLAnchorElement> & {
    href: string;
    children?: ReactNode;
    prefetch?: boolean;
    preserveScroll?: boolean;
}) {
    return (
        <a href={href} {...rest}>
            {children}
        </a>
    );
}

export function usePage() {
    return { props: pageProps, url: '/' };
}
