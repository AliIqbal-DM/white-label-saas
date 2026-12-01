import { Link, usePage } from '@inertiajs/react';
import {
    BarChart,
    BookOpen,
    Contact as ContactIcon,
    CreditCard,
    FileText,
    HelpCircle,
    Home,
    LifeBuoy,
    Link as LinkIcon,
    Mail,
    Settings,
    Shield,
    Upload,
    Users,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

const icons = {
    home: Home,
    users: Users,
    contact: ContactIcon,
    upload: Upload,
    'book-open': BookOpen,
    'life-buoy': LifeBuoy,
    link: LinkIcon,
    mail: Mail,
    settings: Settings,
    'bar-chart': BarChart,
    'file-text': FileText,
    'help-circle': HelpCircle,
    shield: Shield,
    'credit-card': CreditCard,
};

export function BrandIcon({ name, className = 'h-5 w-5 shrink-0' }) {
    const Icon = icons[name] ?? icons.link;

    return <Icon className={className} aria-hidden="true" />;
}

export function isExternal(url) {
    return typeof url !== 'string' || url === '' || url.startsWith('//') || !url.startsWith('/');
}

export function isCurrent(currentUrl, href) {
    if (isExternal(href)) {
        return false;
    }

    const path = currentUrl.split('?')[0];

    return path === href || (href !== '/' && path.startsWith(`${href}/`));
}

export function BrandLink({ href, className, children, current = false }) {
    if (isExternal(href)) {
        return (
            <a href={href} className={className} target="_blank" rel="noopener noreferrer">
                {children}
            </a>
        );
    }

    return (
        <Link href={href} className={className} aria-current={current ? 'page' : undefined}>
            {children}
        </Link>
    );
}

export function BrandMark({ branding, href, tone = 'brand' }) {
    if (!branding) {
        return null;
    }

    const mark = branding.logo_url ? (
        <img
            src={branding.logo_url}
            alt={branding.app_name}
            className="h-10 w-auto max-w-[12rem] object-contain"
        />
    ) : (
        <span className={`text-xl font-semibold ${tone === 'contrast' ? 'text-brand-contrast' : 'text-brand'}`}>
            {branding.app_name}
        </span>
    );

    if (!href) {
        return mark;
    }

    return (
        <Link href={href} className="inline-flex items-center rounded-md focus:outline-none focus:ring-2 focus:ring-accent">
            {mark}
        </Link>
    );
}

export function TenantFooter({ branding }) {
    if (!branding) {
        return null;
    }

    const links = branding.footer_links ?? [];
    const email = branding.support_email;

    if (links.length === 0 && !email) {
        return null;
    }

    return (
        <footer className="border-t border-slate-200 bg-white">
            <div className="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-6 text-sm sm:flex-row sm:items-center sm:justify-between">
                <nav className="flex flex-wrap gap-x-4 gap-y-2" aria-label="Footer">
                    {links.map((link) => (
                        <BrandLink
                            key={`${link.label}-${link.url}`}
                            href={link.url}
                            className="cursor-pointer text-brand transition-colors duration-200 hover:text-accent focus:outline-none focus:ring-2 focus:ring-brand"
                        >
                            {link.label}
                        </BrandLink>
                    ))}
                </nav>
                {email && (
                    <BrandLink
                        href={`mailto:${email}`}
                        className="cursor-pointer text-brand transition-colors duration-200 hover:text-accent focus:outline-none focus:ring-2 focus:ring-brand"
                    >
                        {email}
                    </BrandLink>
                )}
            </div>
        </footer>
    );
}

export function TenantGuestLayout({ children }) {
    const { branding, flash } = usePage().props;

    return (
        <div className="flex min-h-screen flex-col bg-slate-100">
            <div className="flex flex-1 flex-col items-center px-4 pt-8 sm:justify-center">
                <BrandMark branding={branding} />
                {flash?.error && (
                    <div role="alert" className="mt-6 w-full max-w-md rounded-md bg-red-50 p-4 text-sm text-red-800">
                        {flash.error}
                    </div>
                )}
                <div className="mt-6 w-full max-w-md overflow-hidden bg-white px-6 py-4 shadow-sm sm:rounded-lg">
                    {children}
                </div>
            </div>
            <TenantFooter branding={branding} />
        </div>
    );
}

const chainLabels = {
    central: ' (central)',
    owner: ' (owner)',
    admin: ' (admin)',
    user: ' (user)',
};

export function ImpersonationBanner({ impersonation }) {
    const chain = impersonation.chain ?? [];

    return (
        <div className="bg-amber-400 text-stone-950" role="status">
            <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 sm:px-6 lg:px-8">
                <p className="min-w-0 max-w-full flex-1 break-words text-sm font-semibold leading-snug">
                    <span className="sr-only">Impersonating </span>
                    {chain.map((link, index) => (
                        <span key={`${link.kind}-${index}`} className="break-words">
                            {index > 0 && <span aria-hidden="true"> → </span>}
                            {link.name}
                            {chainLabels[link.kind] ?? ''}
                        </span>
                    ))}
                </p>
                {impersonation.canStop && (
                    <Link
                        href={route('tenant.impersonation.stop')}
                        method="post"
                        as="button"
                        className="max-w-full shrink-0 cursor-pointer whitespace-normal break-words rounded-md bg-stone-950 px-3 py-1.5 text-center text-xs font-semibold uppercase tracking-widest text-amber-50 transition-colors duration-200 hover:bg-stone-800 focus:outline-none focus:ring-2 focus:ring-stone-950 focus:ring-offset-2 focus:ring-offset-amber-400"
                    >
                        {impersonation.stopLabel}
                    </Link>
                )}
            </div>
        </div>
    );
}

export function FlashMessages({ flash }) {
    if (!flash?.success && !flash?.error) {
        return null;
    }

    return (
        <div className="mx-auto max-w-7xl space-y-3 px-4 pt-6 sm:px-6 lg:px-8">
            {flash.success && (
                <div role="status" className="rounded-md bg-green-50 p-4 text-sm text-green-800">
                    {flash.success}
                </div>
            )}
            {flash.error && (
                <div role="alert" className="rounded-md bg-red-50 p-4 text-sm text-red-800">
                    {flash.error}
                </div>
            )}
        </div>
    );
}

export function UserMenu({ accountHref, triggerClassName, openUp = false }) {
    const { auth } = usePage().props;
    const [open, setOpen] = useState(false);
    const menuRef = useRef(null);

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const onKey = (event) => {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        };

        const onClick = (event) => {
            if (menuRef.current && !menuRef.current.contains(event.target)) {
                setOpen(false);
            }
        };

        document.addEventListener('keydown', onKey);
        document.addEventListener('mousedown', onClick);

        return () => {
            document.removeEventListener('keydown', onKey);
            document.removeEventListener('mousedown', onClick);
        };
    }, [open]);

    return (
        <div className="relative" ref={menuRef}>
            <button
                type="button"
                className={
                    triggerClassName ??
                    'cursor-pointer rounded-md px-2 py-1.5 text-left text-sm font-medium text-slate-800 transition-colors duration-200 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-brand'
                }
                aria-expanded={open}
                aria-haspopup="menu"
                onClick={() => setOpen((value) => !value)}
            >
                <span className="block max-w-[12rem] truncate">{auth.user?.name}</span>
            </button>
            {open && (
                <div
                    role="menu"
                    className={`absolute right-0 z-20 w-48 rounded-md border border-slate-200 bg-white py-1 shadow-lg ${openUp ? 'bottom-full mb-1' : 'mt-1'}`}
                >
                    <Link
                        href={accountHref}
                        role="menuitem"
                        className="block cursor-pointer px-3 py-2 text-sm text-slate-800 transition-colors duration-200 hover:bg-slate-50 hover:text-brand focus:outline-none focus:ring-2 focus:ring-inset focus:ring-brand"
                        onClick={() => setOpen(false)}
                    >
                        Account
                    </Link>
                    <Link
                        href={route('tenant.logout')}
                        method="post"
                        as="button"
                        role="menuitem"
                        className="block w-full cursor-pointer px-3 py-2 text-left text-sm text-slate-800 transition-colors duration-200 hover:bg-slate-50 hover:text-brand focus:outline-none focus:ring-2 focus:ring-inset focus:ring-brand"
                    >
                        Log out
                    </Link>
                </div>
            )}
        </div>
    );
}

export function SkipLink() {
    return (
        <a
            href="#main"
            className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-white focus:px-3 focus:py-2 focus:text-sm focus:font-medium focus:text-slate-900 focus:shadow focus:outline-none focus:ring-2 focus:ring-brand"
        >
            Skip to content
        </a>
    );
}
