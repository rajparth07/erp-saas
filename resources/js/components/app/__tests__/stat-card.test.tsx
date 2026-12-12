import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vite-plus/test';
import { StatCard } from '@/components/app/stat-card';

vi.mock('@inertiajs/react', () => import('@/test/inertia-mock'));

describe('StatCard', () => {
    it('shows the label and the formatted figure', () => {
        render(<StatCard label="Active members" value={1250} />);

        expect(screen.getByText('Active members')).toBeInTheDocument();
        expect(
            screen.getByText(new Intl.NumberFormat().format(1250)),
        ).toBeInTheDocument();
        expect(screen.queryByRole('link')).not.toBeInTheDocument();
    });

    it('links to the page behind the figure', () => {
        render(
            <StatCard
                label="Unread"
                value={3}
                href="/app/alpha/notifications"
            />,
        );

        expect(screen.getByRole('link')).toHaveAttribute(
            'href',
            '/app/alpha/notifications',
        );
    });

    it('shows a placeholder while loading and a dash for no value', () => {
        const { container, rerender } = render(
            <StatCard label="Orders" value={null} loading />,
        );
        expect(
            container.querySelector('[data-slot="skeleton"]'),
        ).toBeInTheDocument();

        rerender(<StatCard label="Orders" value={null} />);
        expect(screen.getByText('—')).toBeInTheDocument();
    });
});
