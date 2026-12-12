import { router } from '@inertiajs/react';
import {
    Building2,
    LogOut,
    Monitor,
    Moon,
    Search,
    Settings,
    Sun,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { navIcon } from '@/components/shell/nav-icons';
import { Button } from '@/components/ui/button';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
    CommandSeparator,
} from '@/components/ui/command';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useAppearance } from '@/hooks/use-appearance';
import type { Appearance } from '@/hooks/use-appearance';
import { useSwitcherBusinesses } from '@/hooks/use-switcher-businesses';
import type { ShellNavItem } from '@/types';

export type PaletteAccount =
    | {
          kind: 'business-user';
          settingsHref: string;
          onSignOut: () => void;
      }
    | { kind: 'platform-admin'; onSignOut: () => void };

/**
 * ⌘K / Ctrl+K: jump to a page of the current portal, switch business or portal (business users
 * only), change the theme or sign out. Only pages the server already put in the navigation are
 * offered, so nothing appears that the user may not open. Search across records is added by the
 * modules that own them.
 */
export function CommandPalette({
    navigation,
    account,
}: {
    navigation: ShellNavItem[];
    account: PaletteAccount;
}) {
    const [open, setOpen] = useState(false);
    const { updateAppearance } = useAppearance();
    const businesses = useSwitcherBusinesses();
    const isBusinessUser = account.kind === 'business-user';

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            if (
                event.key.toLowerCase() === 'k' &&
                (event.metaKey || event.ctrlKey)
            ) {
                event.preventDefault();
                setOpen((value) => !value);
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    const { load } = businesses;

    useEffect(() => {
        if (open && isBusinessUser) {
            load();
        }
    }, [open, isBusinessUser, load]);

    const run = (action: () => void) => {
        setOpen(false);
        action();
    };

    const themes: { value: Appearance; label: string; icon: typeof Sun }[] = [
        { value: 'light', label: 'Light theme', icon: Sun },
        { value: 'dark', label: 'Dark theme', icon: Moon },
        { value: 'system', label: 'System theme', icon: Monitor },
    ];

    return (
        <>
            <Button
                variant="outline"
                size="sm"
                className="h-9 gap-2 text-muted-foreground md:w-56 md:justify-start"
                onClick={() => setOpen(true)}
                data-test="command-palette-button"
            >
                <Search aria-hidden className="size-4" />
                <span className="hidden md:inline">Search or jump to…</span>
                <span className="sr-only md:hidden">Open command palette</span>
                <kbd className="ml-auto hidden rounded border bg-muted px-1.5 font-mono text-[10px] md:inline">
                    Ctrl K
                </kbd>
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="overflow-hidden p-0 sm:max-w-xl">
                    <DialogTitle className="sr-only">
                        Command palette
                    </DialogTitle>
                    <DialogDescription className="sr-only">
                        Jump to a page or run a quick action.
                    </DialogDescription>
                    <Command>
                        <CommandInput placeholder="Type a page or action…" />
                        <CommandList>
                            <CommandEmpty>Nothing matches.</CommandEmpty>
                            <CommandGroup heading="Go to">
                                {navigation.map((item) => {
                                    const Icon = navIcon(item.icon);

                                    return (
                                        <CommandItem
                                            key={item.href}
                                            value={`go ${item.title}`}
                                            onSelect={() =>
                                                run(() =>
                                                    router.visit(item.href),
                                                )
                                            }
                                        >
                                            <Icon aria-hidden />
                                            {item.title}
                                        </CommandItem>
                                    );
                                })}
                            </CommandGroup>
                            {isBusinessUser &&
                                businesses.state.status === 'ready' &&
                                businesses.state.businesses.length > 0 && (
                                    <CommandGroup heading="Switch business or portal">
                                        {businesses.state.businesses.flatMap(
                                            (business) =>
                                                business.portals.map(
                                                    (portal) => (
                                                        <CommandItem
                                                            key={`${business.slug}-${portal.key}`}
                                                            value={`switch ${business.name} ${portal.label}`}
                                                            onSelect={() =>
                                                                run(() =>
                                                                    router.visit(
                                                                        portal.url,
                                                                    ),
                                                                )
                                                            }
                                                        >
                                                            <Building2
                                                                aria-hidden
                                                            />
                                                            <span className="truncate">
                                                                {business.name}
                                                            </span>
                                                            <span className="ml-auto text-xs text-muted-foreground">
                                                                {portal.label}
                                                            </span>
                                                        </CommandItem>
                                                    ),
                                                ),
                                        )}
                                    </CommandGroup>
                                )}
                            <CommandSeparator />
                            <CommandGroup heading="Preferences">
                                {themes.map((theme) => (
                                    <CommandItem
                                        key={theme.value}
                                        value={`theme ${theme.label}`}
                                        onSelect={() =>
                                            run(() =>
                                                updateAppearance(theme.value),
                                            )
                                        }
                                    >
                                        <theme.icon aria-hidden />
                                        {theme.label}
                                    </CommandItem>
                                ))}
                            </CommandGroup>
                            <CommandGroup heading="Account">
                                {account.kind === 'business-user' && (
                                    <CommandItem
                                        value="account settings profile"
                                        onSelect={() =>
                                            run(() =>
                                                router.visit(
                                                    account.settingsHref,
                                                ),
                                            )
                                        }
                                    >
                                        <Settings aria-hidden />
                                        Account settings
                                    </CommandItem>
                                )}
                                <CommandItem
                                    value="sign out log out"
                                    onSelect={() => run(account.onSignOut)}
                                >
                                    <LogOut aria-hidden />
                                    Sign out
                                </CommandItem>
                            </CommandGroup>
                        </CommandList>
                    </Command>
                </DialogContent>
            </Dialog>
        </>
    );
}
