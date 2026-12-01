import { Link } from '@inertiajs/react';

const tabs = [
    {
        key: 'impersonation',
        label: 'Impersonation',
        route: 'central.impersonations.index',
    },
    {
        key: 'credentials',
        label: 'Credential access',
        route: 'central.audit-events.index',
    },
];

export default function AuditTabs({ current }) {
    return (
        <nav aria-label="Audit sections" className="flex gap-2 overflow-x-auto border-b border-border">
            {tabs.map((tab) => {
                const active = tab.key === current;

                return (
                    <Link
                        key={tab.key}
                        href={route(tab.route)}
                        aria-current={active ? 'page' : undefined}
                        className={
                            'inline-flex min-h-11 shrink-0 cursor-pointer items-center whitespace-nowrap border-b-2 px-3 text-sm font-medium transition-colors duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 ' +
                            (active
                                ? 'border-primary text-text'
                                : 'border-transparent text-muted hover:text-text')
                        }
                    >
                        {tab.label}
                    </Link>
                );
            })}
        </nav>
    );
}
