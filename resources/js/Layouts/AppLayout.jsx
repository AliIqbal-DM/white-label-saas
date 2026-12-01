import FlashMessages from '@/Components/FlashMessages';
import { usePage } from '@inertiajs/react';
import { Menu, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    BrandIcon,
    BrandLink,
    BrandMark,
    ImpersonationBanner,
    isCurrent,
    SkipLink,
    TenantFooter,
    UserMenu,
} from '@/Layouts/TenantChrome';

export default function AppLayout({ children }) {
    const page = usePage();
    const { branding, flash, impersonation } = page.props;
    const pageUrl = page.url ?? '';
    const [open, setOpen] = useState(false);
    const links = [
        { label: 'Home', url: route('tenant.app.dashboard'), icon: 'home' },
        { label: 'My contacts', url: route('tenant.app.contacts.index'), icon: 'contact' },
        { label: 'Imports', url: route('tenant.app.imports.index'), icon: 'upload' },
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
            <header className="border-b border-slate-200 bg-white">
                <div className="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-3">
                    <BrandMark branding={branding} href={route('tenant.app.dashboard')} />
                    <nav className="hidden items-center gap-1 md:flex" aria-label="Workspace">
                        {links.map((link) => (
                            <NavItem key={`${link.label}-${link.url}`} link={link} currentUrl={pageUrl} />
                        ))}
                    </nav>
                    <div className="flex items-center gap-2">
                        <UserMenu accountHref={route('tenant.app.account.edit')} />
                        <button
                            type="button"
                            className="inline-flex h-11 w-11 cursor-pointer items-center justify-center rounded-md text-text focus:outline-none focus-visible:ring-2 focus-visible:ring-brand md:hidden"
                            aria-expanded={open}
                            aria-controls="app-menu"
                            aria-label={open ? 'Close menu' : 'Open menu'}
                            onClick={() => setOpen((value) => !value)}
                        >
                            {open ? <X className="h-5 w-5" aria-hidden="true" /> : <Menu className="h-5 w-5" aria-hidden="true" />}
                        </button>
                    </div>
                </div>
                {open && (
                    <nav id="app-menu" className="border-t border-slate-200 px-4 py-3 md:hidden" aria-label="Workspace">
                        <div className="flex flex-col gap-1">
                            {links.map((link) => (
                                <NavItem key={`${link.label}-${link.url}`} link={link} currentUrl={pageUrl} stacked />
                            ))}
                        </div>
                    </nav>
                )}
            </header>
            <div className="flex min-h-[calc(100vh-4rem)] flex-col">
                <main id="main" className="flex-1">
                    <FlashMessages flash={flash} />
                    {children}
                </main>
                <TenantFooter branding={branding} />
            </div>
        </div>
    );
}

function NavItem({ link, currentUrl, stacked = false }) {
    const active = isCurrent(currentUrl, link.url);

    return (
        <BrandLink
            href={link.url}
            current={active}
            className={
                'inline-flex cursor-pointer items-center gap-2 px-3 py-2 text-sm font-medium transition-colors duration-200 focus:outline-none focus:ring-2 focus:ring-brand ' +
                (stacked ? 'rounded-md ' : 'rounded-md border-b-2 ') +
                (active
                    ? stacked
                        ? 'bg-slate-50 text-accent'
                        : 'border-accent text-accent'
                    : stacked
                      ? 'border-transparent text-slate-700 hover:bg-slate-50 hover:text-brand'
                      : 'border-transparent text-slate-700 hover:text-brand')
            }
        >
            <BrandIcon name={link.icon} />
            <span>{link.label}</span>
        </BrandLink>
    );
}
