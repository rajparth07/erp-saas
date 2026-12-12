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
import { CommandPalette } from '@/components/shell/command-palette';
import { resetSwitcherBusinesses } from '@/hooks/use-switcher-businesses';
import { router } from '@/test/inertia-mock';

vi.mock('@inertiajs/react', () => import('@/test/inertia-mock'));

const navigation = [
    { title: 'Dashboard', href: '/app/alpha', icon: 'dashboard' },
    { title: 'Team', href: '/app/alpha/team', icon: 'team' },
];

const businesses = {
    businesses: [
        {
            name: 'Bravo',
            slug: 'bravo',
            status: 'active',
            url: '/app/bravo',
            portals: [
                {
                    key: 'warehouse',
                    label: 'Warehouse/Dispatch',
                    url: '/warehouse/bravo',
                },
            ],
        },
    ],
};

describe('CommandPalette', () => {
    beforeEach(() => {
        resetSwitcherBusinesses();
        router.visit.mockReset();
        vi.stubGlobal(
            'fetch',
            vi.fn(async () => new Response(JSON.stringify(businesses))),
        );
    });

    afterEach(() => vi.unstubAllGlobals());

    it('opens with Ctrl+K and goes to a page of the current portal', async () => {
        render(
            <CommandPalette
                navigation={navigation}
                account={{
                    kind: 'business-user',
                    settingsHref: '/settings/profile',
                    onSignOut: () => {},
                }}
            />,
        );
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();

        await userEvent.keyboard('{Control>}k{/Control}');
        expect(
            screen.getByRole('dialog', { name: 'Command palette' }),
        ).toBeInTheDocument();

        await userEvent.type(screen.getByRole('combobox'), 'team');
        expect(screen.queryByText('Dashboard')).not.toBeInTheDocument();
        await userEvent.keyboard('{Enter}');

        expect(router.visit).toHaveBeenCalledWith('/app/alpha/team');
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    });

    it("offers the user's other businesses and portals once opened", async () => {
        render(
            <CommandPalette
                navigation={navigation}
                account={{
                    kind: 'business-user',
                    settingsHref: '/settings/profile',
                    onSignOut: () => {},
                }}
            />,
        );
        expect(fetch).not.toHaveBeenCalled();

        await userEvent.click(
            screen.getByRole('button', { name: /Search or jump to/ }),
        );

        expect(await screen.findByText('Bravo')).toBeInTheDocument();
        expect(fetch).toHaveBeenCalledOnce();
        await userEvent.click(screen.getByText('Bravo'));
        expect(router.visit).toHaveBeenCalledWith('/warehouse/bravo');
    });

    it('never offers businesses or account settings to a platform admin', async () => {
        const onSignOut = vi.fn();
        render(
            <CommandPalette
                navigation={[
                    { title: 'Overview', href: '/platform', icon: 'dashboard' },
                ]}
                account={{ kind: 'platform-admin', onSignOut }}
            />,
        );

        await userEvent.keyboard('{Control>}k{/Control}');

        expect(fetch).not.toHaveBeenCalled();
        expect(screen.queryByText('Account settings')).not.toBeInTheDocument();
        await userEvent.click(screen.getByText('Sign out'));
        expect(onSignOut).toHaveBeenCalledOnce();
    });
});
