import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vite-plus/test';
import { NotificationBell } from '@/components/shell/notification-bell';

vi.mock('@inertiajs/react', () => import('@/test/inertia-mock'));

describe('NotificationBell', () => {
    it('links to the list and announces the unread count', () => {
        render(
            <NotificationBell href="/portal/alpha/notifications" unread={3} />,
        );

        const bell = screen.getByRole('link', {
            name: 'Notifications, 3 unread',
        });
        expect(bell).toHaveAttribute('href', '/portal/alpha/notifications');
        expect(bell).toHaveTextContent('3');
    });

    it('caps the badge and hides it when nothing is unread', () => {
        const { rerender } = render(
            <NotificationBell href="/app/alpha/notifications" unread={240} />,
        );
        expect(screen.getByText('99+')).toBeInTheDocument();

        rerender(
            <NotificationBell href="/app/alpha/notifications" unread={0} />,
        );
        expect(
            screen.getByRole('link', { name: 'Notifications, none unread' }),
        ).not.toHaveTextContent(/\d/);
    });
});
