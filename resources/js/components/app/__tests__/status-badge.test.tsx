import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vite-plus/test';
import { StatusBadge } from '@/components/app/status-badge';

describe('StatusBadge', () => {
    it('takes the label and colour from the generated PHP enum', () => {
        render(<StatusBadge enum="MembershipStatus" value="suspended" />);

        const badge = screen.getByText('Suspended');
        expect(badge).toHaveAttribute('data-tone', 'warning');
    });

    it('uses the business status tones', () => {
        render(<StatusBadge enum="TenantStatus" value="past_due" />);

        expect(screen.getByText('Payment overdue')).toHaveAttribute(
            'data-tone',
            'warning',
        );
    });

    it('shows an unknown value as-is in the neutral colour', () => {
        render(<StatusBadge enum="MembershipStatus" value="archived" />);

        expect(screen.getByText('archived')).toHaveAttribute(
            'data-tone',
            'neutral',
        );
    });
});
