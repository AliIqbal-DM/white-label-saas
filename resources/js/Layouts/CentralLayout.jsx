import ApplicationLogo from '@/Components/ApplicationLogo';
import Dropdown from '@/Components/Dropdown';
import FlashMessages from '@/Components/FlashMessages';
import NavLink from '@/Components/NavLink';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink';
import { Link, usePage } from '@inertiajs/react';
import { Menu, X } from 'lucide-react';
import { useState } from 'react';

export default function CentralLayout({ header, children }) {
    const { auth, flash } = usePage().props;
    const user = auth.user;
    const auditLog = Boolean(auth.abilities?.auditLog);
    const [open, setOpen] = useState(false);

    return (
        <div className="min-h-screen overflow-x-clip bg-surface-muted">
            <nav className="border-b border-border bg-surface">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="flex h-16 justify-between">
                        <div className="flex min-w-0">
                            <div className="flex shrink-0 items-center">
                                <Link
                                    href={route('central.dashboard')}
                                    className="rounded-md focus:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                                    aria-label="Central home"
                                >
                                    <ApplicationLogo className="block h-9 w-auto fill-current text-text" />
                                </Link>
                            </div>

                            <div className="hidden space-x-8 sm:ms-10 sm:flex">
                                <NavLink
                                    href={route('central.dashboard')}
                                    active={route().current('central.dashboard')}
                                >
                                    Dashboard
                                </NavLink>
                                <NavLink
                                    href={route('central.tenants.index')}
                                    active={route().current('central.tenants.*')}
                                >
                                    Tenants
                                </NavLink>
                                {auditLog && (
                                    <NavLink
                                        href={route('central.impersonations.index')}
                                        active={
                                            route().current('central.impersonations.index') ||
                                            route().current('central.audit-events.index')
                                        }
                                    >
                                        Audit log
                                    </NavLink>
                                )}
                            </div>
                        </div>

                        <div className="hidden sm:ms-6 sm:flex sm:items-center">
                            <Dropdown>
                                <Dropdown.Trigger>
                                    <button
                                        type="button"
                                        className="inline-flex min-h-11 cursor-pointer items-center rounded-md px-3 text-sm font-medium text-muted transition-colors duration-200 hover:text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                                    >
                                        {user.name}
                                        <svg
                                            className="ms-2 h-4 w-4"
                                            xmlns="http://www.w3.org/2000/svg"
                                            viewBox="0 0 20 20"
                                            fill="currentColor"
                                            aria-hidden="true"
                                        >
                                            <path
                                                fillRule="evenodd"
                                                d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                                clipRule="evenodd"
                                            />
                                        </svg>
                                    </button>
                                </Dropdown.Trigger>

                                <Dropdown.Content>
                                    <Dropdown.Link href={route('central.logout')} method="post" as="button">
                                        Log out
                                    </Dropdown.Link>
                                </Dropdown.Content>
                            </Dropdown>
                        </div>

                        <div className="flex items-center sm:hidden">
                            <button
                                type="button"
                                onClick={() => setOpen((value) => !value)}
                                className="inline-flex h-11 w-11 cursor-pointer items-center justify-center rounded-md text-text transition-colors duration-200 hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                                aria-expanded={open}
                                aria-controls="central-menu"
                                aria-label={open ? 'Close menu' : 'Open menu'}
                            >
                                {open ? (
                                    <X className="h-6 w-6" aria-hidden="true" />
                                ) : (
                                    <Menu className="h-6 w-6" aria-hidden="true" />
                                )}
                            </button>
                        </div>
                    </div>
                </div>

                <div id="central-menu" className={(open ? 'block' : 'hidden') + ' border-t border-border sm:hidden'}>
                    <div className="space-y-1 pb-3 pt-2">
                        <ResponsiveNavLink
                            href={route('central.dashboard')}
                            active={route().current('central.dashboard')}
                        >
                            Dashboard
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            href={route('central.tenants.index')}
                            active={route().current('central.tenants.*')}
                        >
                            Tenants
                        </ResponsiveNavLink>
                        {auditLog && (
                            <ResponsiveNavLink
                                href={route('central.impersonations.index')}
                                active={
                                    route().current('central.impersonations.index') ||
                                    route().current('central.audit-events.index')
                                }
                            >
                                Audit log
                            </ResponsiveNavLink>
                        )}
                    </div>

                    <div className="border-t border-border pb-3 pt-4">
                        <div className="px-4">
                            <div className="text-base font-medium text-text">{user.name}</div>
                            <div className="text-sm text-muted">{user.email}</div>
                        </div>
                        <div className="mt-3 space-y-1">
                            <ResponsiveNavLink method="post" href={route('central.logout')} as="button">
                                Log out
                            </ResponsiveNavLink>
                        </div>
                    </div>
                </div>
            </nav>

            {header && (
                <header className="border-b border-border bg-surface">
                    <div className="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">{header}</div>
                </header>
            )}

            <main>
                <FlashMessages flash={flash} />
                {children}
            </main>
        </div>
    );
}
