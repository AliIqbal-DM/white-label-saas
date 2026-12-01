import FlashMessages from '@/Components/FlashMessages';
import { usePage } from '@inertiajs/react';
import { Menu, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    BrandIcon,
    BrandLink,
    ImpersonationBanner,
    isCurrent,
    SkipLink,
    TenantFooter,
    UserMenu,
} from '@/Layouts/TenantChrome';

export default function AdminLayout({ children }) {
    const page = usePage();
    const { branding, flash, impersonation } = page.props;
    const pageUrl = page.url ?? '';
    const [open, setOpen] = useState(false);
    const links = [
        { label: 'Dashboard', url: route('tenant.admin.dashboard'), icon: 'home' },
        { label: 'Users', url: route('tenant.admin.users.index'), icon: 'users' },
        { label: 'Contacts', url: route('tenant.admin.contacts.index'), icon: 'contact' },
        { label: 'Imports', url: route('tenant.admin.imports.index'), icon: 'upload' },
        { label: 'Settings', url: route('tenant.admin.settings'), icon: 'settings' },
        ...(branding?.sidebar_links ?? []),
    ];

    useEffect(() => {
        setOpen(false);
    }, [pageUrl]);

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const onKey = (event) => {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        };

        document.addEventListener('keydown', onKey);

        return () => document.removeEventListener('keydown', onKey);
    }, [open]);

    return (
        <div className="min-h-screen overflow-x-clip bg-surface-muted">
            <SkipLink />
            {impersonation && <ImpersonationBanner impersonation={impersonation} />}
            <div className="flex items-center justify-between bg-brand px-4 py-3 text-brand-contrast md:hidden">
                <div className="flex min-w-0 items-center gap-2">
                    <span className="truncate text-base font-semibold">{branding?.app_name}</span>
                    <span className="shrink-0 rounded bg-black/15 px-1.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide">
                        Admin
                    </span>
                </div>
                <button
                    type="button"
                    className="inline-flex h-11 w-11 cursor-pointer items-center justify-center rounded-md focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 focus-visible:ring-offset-brand"
                    aria-expanded={open}
                    aria-controls="admin-sidebar"
                    aria-label={open ? 'Close menu' : 'Open menu'}
                    onClick={() => setOpen((value) => !value)}
                >
                    {open ? <X className="h-5 w-5" aria-hidden="true" /> : <Menu className="h-5 w-5" aria-hidden="true" />}
                </button>
            </div>

            <div className="md:flex">
                {open && (
                    <button
                        type="button"
                        className="fixed inset-0 z-30 cursor-pointer bg-slate-900/40 md:hidden"
                        aria-label="Close menu"
                        onClick={() => setOpen(false)}
                    />
                )}
                <aside
                    id="admin-sidebar"
                    className={`${open ? 'flex' : 'hidden'} fixed inset-y-0 left-0 z-40 w-72 flex-col bg-brand text-brand-contrast motion-reduce:transition-none md:static md:flex md:min-h-screen md:shrink-0`}
                >
                    <div className="hidden items-center gap-2 px-4 py-5 md:flex">
                        {branding?.logo_url && (
                            <span className="inline-flex rounded-md bg-white p-1">
                                <img
                                    src={branding.logo_url}
                                    alt=""
                                    className="h-8 w-auto max-w-[8rem] object-contain"
                                />
                            </span>
                        )}
                        <div className="min-w-0">
                            <p className="truncate text-base font-semibold leading-tight">{branding?.app_name}</p>
                            <p className="text-xs font-semibold uppercase tracking-wide text-brand-contrast/80">Admin</p>
                        </div>
                    </div>
                    <div className="flex items-center justify-between px-4 py-4 md:hidden">
                        <p className="text-sm font-semibold">Menu</p>
                        <button
                            type="button"
                            className="cursor-pointer rounded-md p-2 focus:outline-none focus:ring-2 focus:ring-accent"
                            aria-label="Close menu"
                            onClick={() => setOpen(false)}
                        >
                            <X className="h-5 w-5" aria-hidden="true" />
                        </button>
                    </div>
                    <nav className="flex flex-1 flex-col gap-1 px-3" aria-label="Admin">
                        {links.map((link) => {
                            const active = isCurrent(pageUrl, link.url);

                            return (
                                <BrandLink
                                    key={`${link.label}-${link.url}`}
                                    href={link.url}
                                    current={active}
                                    className={
                                        'inline-flex cursor-pointer items-center gap-3 rounded-md px-3 py-2 text-sm transition-colors duration-200 focus:outline-none focus:ring-2 focus:ring-accent focus:ring-offset-2 focus:ring-offset-brand ' +
                                        (active
                                            ? 'bg-black/15 font-semibold shadow-[inset_3px_0_0_0_var(--accent)]'
                                            : 'font-medium hover:bg-black/10')
                                    }
                                >
                                    <BrandIcon name={link.icon} />
                                    <span>{link.label}</span>
                                </BrandLink>
                            );
                        })}
                    </nav>
                    <div className="border-t border-black/10 px-3 py-3">
                        <UserMenu
                            accountHref={route('tenant.admin.account.edit')}
                            openUp
                            triggerClassName="w-full cursor-pointer rounded-md px-2 py-1.5 text-left text-sm font-medium text-brand-contrast transition-colors duration-200 hover:bg-black/10 focus:outline-none focus:ring-2 focus:ring-accent"
                        />
                    </div>
                </aside>

                <div className="flex min-w-0 flex-1 flex-col">
                    <main id="main" className="flex-1">
                        <FlashMessages flash={flash} />
                        {children}
                    </main>
                    <TenantFooter branding={branding} />
                </div>
            </div>
        </div>
    );
}
