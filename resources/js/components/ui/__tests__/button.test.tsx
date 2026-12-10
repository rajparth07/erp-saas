import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vite-plus/test';
import { Button } from '@/components/ui/button';

describe('Button', () => {
    it('renders its label and handles clicks', async () => {
        const onClick = vi.fn();
        render(<Button onClick={onClick}>Approve sheet</Button>);

        await userEvent.click(
            screen.getByRole('button', { name: 'Approve sheet' }),
        );

        expect(onClick).toHaveBeenCalledOnce();
    });

    it('does not fire clicks when disabled', async () => {
        const onClick = vi.fn();
        render(
            <Button onClick={onClick} disabled>
                Approve sheet
            </Button>,
        );

        await userEvent.click(screen.getByRole('button'));

        expect(onClick).not.toHaveBeenCalled();
        expect(screen.getByRole('button')).toBeDisabled();
    });
});
