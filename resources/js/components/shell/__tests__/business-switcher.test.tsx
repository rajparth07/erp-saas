import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { BusinessSwitcher } from '@/components/shell/business-switcher';
import { resetSwitcherBusinesses } from '@/hooks/use-switcher-businesses';

vi.mock('@inertiajs/react', () => import('@/test/inertia-mock'));

const list = {
    businesses: [
        {
            name: 'Alpha',
            slug: 'alpha',
            status: 'active',
            url: '/app/alpha',
            portals: [
                { key: 'app', label: 'Owner/Admin', url: '/app/alpha' },
                {
                    key: 'warehouse',
                    label: 'Warehouse/Dispatch',
                    url: '/warehouse/alpha',
                },
            ],
        },
        {
            name: 'Bravo',
            slug: 'bravo',
            status: 'past_due',
            url: '/portal/bravo',
            portals: [
                {
                    key: 'manufacturer',
                    label: 'Manufacturer',
                    url: '/portal/bravo',
                },
            ],
        },
    ],
};

describe('BusinessSwitcher', () => {
    beforeEach(() => resetSwitcherBusinesses());
    afterEach(() => vi.unstubAllGlobals());

    it('loads nothing until opened, then lists businesses and their portals', async () => {
        const fetchMock = vi.fn(async () => new Response(JSON.stringify(list)));
        vi.stubGlobal('fetch', fetchMock);

        render(
            <BusinessSwitcher
                current={{ slug: 'alpha', name: 'Alpha', portal: 'app' }}
            />,
        );
        expect(fetchMock).not.toHaveBeenCalled();

        await userEvent.click(
            screen.getByRole('button', { name: /Switch business or portal/ }),
        );

        const current = await screen.findByRole('menuitem', {
            name: 'Owner/Admin',
        });
        expect(fetchMock).toHaveBeenCalledOnce();
        expect(current).toHaveAttribute('aria-current', 'page');
        expect(
            screen.getByRole('menuitem', { name: 'Warehouse/Dispatch' }),
        ).toHaveAttribute('href', '/warehouse/alpha');
        expect(screen.getByText('Payment overdue')).toBeInTheDocument();
        expect(
            screen.getByRole('menuitem', { name: 'All businesses' }),
        ).toHaveAttribute('href', '/businesses?choose=1');
    });

    it('offers a retry when the list fails to load', async () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(async () => new Response('', { status: 500 })),
        );

        render(<BusinessSwitcher current={null} />);
        await userEvent.click(
            screen.getByRole('button', { name: /Switch business or portal/ }),
        );

        expect(
            await screen.findByText("Your businesses couldn't be loaded."),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: 'Try again' }),
        ).toBeInTheDocument();
    });
});
