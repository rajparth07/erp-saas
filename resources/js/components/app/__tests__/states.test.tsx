import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vite-plus/test';
import { ConfirmDialog } from '@/components/app/confirm-dialog';
import { EmptyState } from '@/components/app/empty-state';
import { ErrorState } from '@/components/app/error-state';

describe('EmptyState and ErrorState', () => {
    it('explains an empty list', () => {
        render(
            <EmptyState
                title="No invitations"
                description="Invite someone above."
            />,
        );

        expect(screen.getByText('No invitations')).toBeInTheDocument();
        expect(screen.getByText('Invite someone above.')).toBeInTheDocument();
    });

    it('announces an error and offers a retry', async () => {
        const onRetry = vi.fn();
        render(<ErrorState onRetry={onRetry} />);

        expect(screen.getByRole('alert')).toHaveTextContent(
            'Something went wrong',
        );
        await userEvent.click(
            screen.getByRole('button', { name: 'Try again' }),
        );
        expect(onRetry).toHaveBeenCalledOnce();
    });
});

describe('ConfirmDialog', () => {
    it('confirms or cancels', async () => {
        const onConfirm = vi.fn();
        const onOpenChange = vi.fn();
        render(
            <ConfirmDialog
                open
                onOpenChange={onOpenChange}
                title="Suspend Asha?"
                description="They will be signed out."
                confirmLabel="Suspend"
                destructive
                onConfirm={onConfirm}
            />,
        );

        expect(
            screen.getByRole('dialog', { name: 'Suspend Asha?' }),
        ).toBeInTheDocument();
        await userEvent.click(screen.getByRole('button', { name: 'Suspend' }));
        expect(onConfirm).toHaveBeenCalledOnce();

        await userEvent.click(screen.getByRole('button', { name: 'Cancel' }));
        expect(onOpenChange).toHaveBeenCalledWith(false);
    });

    it('disables both buttons while processing', () => {
        render(
            <ConfirmDialog
                open
                onOpenChange={() => {}}
                title="Revoke?"
                description="The link stops working."
                confirmLabel="Revoke"
                processing
                onConfirm={() => {}}
            />,
        );

        expect(screen.getByRole('button', { name: 'Revoke' })).toBeDisabled();
        expect(screen.getByRole('button', { name: 'Cancel' })).toBeDisabled();
    });
});
