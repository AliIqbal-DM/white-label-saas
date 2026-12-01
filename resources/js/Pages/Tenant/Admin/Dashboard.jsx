import PageHeader from '@/Components/PageHeader';
import StatusBadge from '@/Components/StatusBadge';
import AdminLayout from '@/Layouts/AdminLayout';
import { useListState } from '@/lib/useListState';
import ListRegion from '@/Components/ListRegion';
import { Head, Link } from '@inertiajs/react';
import { FileUp, UserPlus } from 'lucide-react';

export default function Dashboard({
    userCount = 0,
    adminCount = 0,
    contactCount = 0,
    sharedContactCount = 0,
    recentImports = [],
}) {
    const list = useListState(recentImports.length);
    const stats = [
        { label: 'Users', value: userCount },
        { label: 'Admins', value: adminCount },
        { label: 'Contacts', value: contactCount },
        { label: 'Shared contacts', value: sharedContactCount },
    ];

    return (
        <AdminLayout>
            <Head title="Dashboard" />
            <div className="ui-page">
                <PageHeader
                    title="Dashboard"
                    description="Workspace totals for the last week of imports."
                    actions={
                        <>
                            <Link
                                href={route('tenant.admin.users.create')}
                                className="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md bg-brand px-4 text-sm font-semibold text-brand-contrast transition-opacity duration-200 hover:opacity-90 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                            >
                                <UserPlus className="h-4 w-4" aria-hidden="true" />
                                Add user
                            </Link>
                            <Link
                                href={route('tenant.admin.imports.create')}
                                className="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-border bg-surface px-4 text-sm font-semibold text-text transition-colors duration-200 hover:border-brand hover:text-brand focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                            >
                                <FileUp className="h-4 w-4" aria-hidden="true" />
                                Import CSV
                            </Link>
                        </>
                    }
                />

                <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {stats.map((stat) => (
                        <div key={stat.label} className="ui-card p-5">
                            <dt className="text-sm font-medium text-muted">{stat.label}</dt>
                            <dd className="mt-2 text-3xl font-semibold text-text">{stat.value}</dd>
                        </div>
                    ))}
                </dl>

                <section className="ui-card p-5">
                    <h2 className="text-base font-semibold text-text">Imports in the last 7 days</h2>
                    <div className="mt-4">
                        <ListRegion
                            status={list.status}
                            onRetry={list.retry}
                            brand
                            emptyTitle="No imports this week"
                            emptyMessage="Recent import totals will show up here."
                        >
                            <ul className="divide-y divide-border">
                                {recentImports.map((item) => (
                                    <li key={item.status} className="flex items-center justify-between gap-3 py-3">
                                        <StatusBadge status={item.status} label={item.label} />
                                        <span className="text-sm font-semibold text-text">{item.count}</span>
                                    </li>
                                ))}
                            </ul>
                        </ListRegion>
                    </div>
                </section>
            </div>
        </AdminLayout>
    );
}
