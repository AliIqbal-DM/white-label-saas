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
    Users,
} from 'lucide-react';

const icons = {
    home: Home,
    users: Users,
    contact: ContactIcon,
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

function BrandIcon({ name }) {
    const Icon = icons[name] ?? icons.link;

    return <Icon className="h-5 w-5 shrink-0" aria-hidden="true" />;
}

function isExternal(url) {
    return typeof url !== 'string' || url === '' || url.startsWith('//') || !url.startsWith('/');
}

function isCurrent(currentUrl, href) {
    if (isExternal(href)) {
        return false;
    }

    const path = currentUrl.split('?')[0];

    return path === href || (href !== '/' && path.startsWith(`${href}/`));
}

function BrandLink({ href, className, children, current = false }) {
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

function BrandMark({ branding, href }) {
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
        <span className="text-xl font-semibold text-brand">{branding.app_name}</span>
    );

    if (!href) {
        return mark;
    }

    return (
        <Link href={href} className="inline-flex items-center focus:outline-none focus:ring-2 focus:ring-brand">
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
        <footer className="border-t border-gray-200 bg-white">
            <div className="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-6 text-sm sm:flex-row sm:items-center sm:justify-between">
                <nav className="flex flex-wrap gap-x-4 gap-y-2" aria-label="Footer">
                    {links.map((link) => (
                        <BrandLink
                            key={`${link.label}-${link.url}`}
                            href={link.url}
                            className="text-brand hover:text-accent focus:outline-none focus:ring-2 focus:ring-brand"
                        >
                            {link.label}
                        </BrandLink>
                    ))}
                </nav>
                {email && (
                    <BrandLink
                        href={`mailto:${email}`}
                        className="text-brand hover:text-accent focus:outline-none focus:ring-2 focus:ring-brand"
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
        <div className="flex min-h-screen flex-col bg-gray-100">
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

function builtInLinks(abilities) {
    const items = [
        { label: 'Dashboard', url: route('tenant.dashboard'), icon: 'home' },
        { label: 'Contacts', url: route('tenant.contacts.index'), icon: 'contact' },
    ];

    if (abilities?.users) {
        items.push({ label: 'Users', url: route('tenant.users.index'), icon: 'users' });
    }

    items.push({ label: 'My account', url: route('tenant.account.edit'), icon: 'settings' });

    return items;
}

function SidebarLink({ link, currentUrl }) {
    const active = isCurrent(currentUrl, link.url);

    return (
        <BrandLink
            href={link.url}
            current={active}
            className={
                'inline-flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-brand ' +
                (active ? 'bg-brand text-brand-contrast' : 'text-gray-700 hover:bg-gray-100 hover:text-brand')
            }
        >
            <BrandIcon name={link.icon} />
            <span>{link.label}</span>
        </BrandLink>
    );
}

const roleLabels = {
    admin: 'Admin',
    user: 'User',
};

function ImpersonationBanner({ impersonation }) {
    const role = roleLabels[impersonation.role] ?? impersonation.role;

    return (
        <div className="bg-amber-400 text-stone-950">
            <div className="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8">
                <div>
                    <p className="text-sm font-semibold">You are impersonating {impersonation.name}</p>
                    <p className="text-xs text-stone-800">
                        {role}
                        {impersonation.impersonator ? ` · started by ${impersonation.impersonator}` : ''}
                    </p>
                </div>
                <Link
                    href={route('tenant.impersonation.stop')}
                    method="post"
                    as="button"
                    className="shrink-0 rounded-md bg-stone-950 px-3 py-1.5 text-xs font-semibold uppercase tracking-widest text-amber-50 hover:bg-stone-800 focus:outline-none focus:ring-2 focus:ring-stone-950"
                >
                    Stop
                </Link>
            </div>
        </div>
    );
}

export default function TenantLayout({ children }) {
    const page = usePage();
    const { auth, branding, flash, impersonation } = page.props;
    const pageUrl = page.url ?? '';
    const links = branding?.sidebar_links ?? [];

    return (
        <div className="min-h-screen bg-gray-100">
            {/* In normal flow, above the sidebar, so its height is reserved
                and it cannot cover the page. Colours are fixed amber and
                stone: tenant branding must not restyle this warning. */}
            {impersonation && <ImpersonationBanner impersonation={impersonation} />}
            <div className="md:flex">
            <aside className="flex w-full flex-col border-b border-gray-200 bg-white md:min-h-screen md:w-64 md:shrink-0 md:border-b-0 md:border-r">
                <div className="px-4 py-5">
                    <BrandMark branding={branding} href={route('tenant.dashboard')} />
                </div>

                <nav className="flex flex-1 flex-col gap-1 px-3" aria-label="Sidebar">
                    {builtInLinks(auth?.abilities).map((link) => (
                        <SidebarLink key={link.url} link={link} currentUrl={pageUrl} />
                    ))}
                    {links.map((link) => (
                        <SidebarLink key={`${link.label}-${link.url}`} link={link} currentUrl={pageUrl} />
                    ))}
                </nav>

                <div className="border-t border-gray-200 px-4 py-4">
                    <p className="truncate text-sm font-medium text-gray-800">{auth.user?.name}</p>
                    <Link
                        href={route('tenant.logout')}
                        method="post"
                        as="button"
                        className="mt-3 text-sm text-brand hover:text-accent focus:outline-none focus:ring-2 focus:ring-brand"
                    >
                        Log out
                    </Link>
                </div>
            </aside>

            <div className="flex min-w-0 flex-1 flex-col">
                <main className="flex-1">
                    {(flash?.success || flash?.error) && (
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
                    )}
                    {children}
                </main>
                <TenantFooter branding={branding} />
            </div>
            </div>
        </div>
    );
}
