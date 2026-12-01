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
        <nav
            aria-label="Audit sections"
            className="flex gap-6 overflow-x-auto border-b border-gray-200"
        >
            {tabs.map((tab) => {
                const active = tab.key === current;

                return (
                    <Link
                        key={tab.key}
                        href={route(tab.route)}
                        aria-current={active ? 'page' : undefined}
                        className={
                            'shrink-0 cursor-pointer whitespace-nowrap border-b-2 px-1 pb-3 text-sm font-medium transition-colors duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 ' +
                            (active
                                ? 'border-indigo-500 text-gray-900'
                                : 'border-transparent text-gray-600 hover:text-gray-900')
                        }
                    >
                        {tab.label}
                    </Link>
                );
            })}
        </nav>
    );
}
