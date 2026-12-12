import { useCallback, useSyncExternalStore } from 'react';
import { switcher } from '@/routes/businesses';
import type { SwitcherBusiness } from '@/types';

type State =
    | { status: 'idle' }
    | { status: 'loading' }
    | { status: 'ready'; businesses: SwitcherBusiness[] }
    | { status: 'error' };

/** How long a loaded list is reused before it is fetched again. */
const FRESH_FOR_MS = 60_000;

let state: State = { status: 'idle' };
let loadedAt = 0;
const listeners = new Set<() => void>();

function set(next: State): void {
    state = next;
    listeners.forEach((listener) => listener());
}

/**
 * The businesses for the switcher and the command palette. Fetched only when one of them is
 * opened (listing memberships across businesses is an audited bypass on the server), then reused
 * for a minute by both.
 */
export async function loadSwitcherBusinesses(force = false): Promise<void> {
    const fresh =
        state.status === 'ready' && Date.now() - loadedAt < FRESH_FOR_MS;

    if (state.status === 'loading' || (fresh && !force)) {
        return;
    }

    set({ status: 'loading' });

    try {
        const response = await fetch(switcher.url(), {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        const body = (await response.json()) as {
            businesses: SwitcherBusiness[];
        };
        loadedAt = Date.now();
        set({ status: 'ready', businesses: body.businesses });
    } catch {
        set({ status: 'error' });
    }
}

/** Test helper: forget the loaded list. */
export function resetSwitcherBusinesses(): void {
    loadedAt = 0;
    set({ status: 'idle' });
}

export function useSwitcherBusinesses(): {
    state: State;
    load: (force?: boolean) => void;
} {
    const current = useSyncExternalStore(
        (listener) => {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },
        () => state,
        () => state,
    );

    const load = useCallback((force = false) => {
        void loadSwitcherBusinesses(force);
    }, []);

    return { state: current, load };
}
