import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { DataTable } from '@/components/app/data-table';
import type { Column } from '@/components/app/data-table';
import { router } from '@/test/inertia-mock';

vi.mock('@inertiajs/react', () => import('@/test/inertia-mock'));

type Row = { id: number; name: string; total: number };

const columns: Column<Row>[] = [
    { key: 'name', header: 'Name', cell: (r) => r.name, sortKey: 'name' },
    {
        key: 'total',
        header: 'Total',
        cell: (r) => r.total,
        align: 'right',
        hideOnMobile: true,
    },
];

const rows: Row[] = [
    { id: 1, name: 'Alpha', total: 3 },
    { id: 2, name: 'Bravo', total: 7 },
];

describe('DataTable', () => {
    beforeEach(() => {
        router.get.mockReset();
        window.history.replaceState({}, '', '/app/alpha/things?filter=x');
    });

    it('renders a captioned table and a card list for small screens', () => {
        render(
            <DataTable
                caption="Things"
                columns={columns}
                rows={rows}
                rowKey={(r) => r.id}
                empty={<p>Nothing</p>}
            />,
        );

        const table = screen.getByRole('table', { name: 'Things' });
        expect(within(table).getAllByRole('row')).toHaveLength(3);
        const cards = screen.getByRole('list', { name: 'Things' });
        expect(within(cards).getAllByRole('listitem')).toHaveLength(2);
        expect(within(cards).queryByText('Total')).not.toBeInTheDocument();
    });

    it('shows the empty state when there are no rows', () => {
        render(
            <DataTable
                caption="Things"
                columns={columns}
                rows={[]}
                rowKey={(r) => r.id}
                empty={<p>Nothing here yet</p>}
            />,
        );

        expect(screen.getByText('Nothing here yet')).toBeInTheDocument();
        expect(screen.queryByRole('table')).not.toBeInTheDocument();
    });

    it('asks the server to sort, keeping filters and toggling direction', async () => {
        const { rerender } = render(
            <DataTable
                caption="Things"
                columns={columns}
                rows={rows}
                rowKey={(r) => r.id}
                sort={{ key: null, direction: 'asc' }}
                empty={null}
            />,
        );

        await userEvent.click(screen.getByRole('button', { name: /Name/ }));
        expect(router.get).toHaveBeenLastCalledWith(
            '/app/alpha/things?filter=x&sort=name&direction=asc',
            {},
            expect.objectContaining({ preserveState: true }),
        );

        rerender(
            <DataTable
                caption="Things"
                columns={columns}
                rows={rows}
                rowKey={(r) => r.id}
                sort={{ key: 'name', direction: 'asc' }}
                empty={null}
            />,
        );
        expect(
            screen.getByRole('columnheader', { name: /Name/ }),
        ).toHaveAttribute('aria-sort', 'ascending');

        await userEvent.click(screen.getByRole('button', { name: /Name/ }));
        expect(router.get).toHaveBeenLastCalledWith(
            '/app/alpha/things?filter=x&sort=name&direction=desc',
            {},
            expect.anything(),
        );
    });

    it('links to the next page and disables a missing one', () => {
        render(
            <DataTable
                caption="Things"
                columns={columns}
                rows={rows}
                rowKey={(r) => r.id}
                pagination={{
                    previous: null,
                    next: '/app/alpha/things?cursor=abc',
                    nextLabel: 'Older',
                    previousLabel: 'Newer',
                }}
                empty={null}
            />,
        );

        expect(screen.getByRole('link', { name: 'Older' })).toHaveAttribute(
            'href',
            '/app/alpha/things?cursor=abc',
        );
        expect(screen.getByRole('button', { name: 'Newer' })).toBeDisabled();
    });

    it('shows skeleton rows while loading', () => {
        render(
            <DataTable
                caption="Things"
                columns={columns}
                rows={rows}
                rowKey={(r) => r.id}
                loading
                empty={null}
            />,
        );

        expect(screen.getByLabelText('Things: loading')).toHaveAttribute(
            'aria-busy',
            'true',
        );
    });
});
