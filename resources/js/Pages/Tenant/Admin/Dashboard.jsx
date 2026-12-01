import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link } from '@inertiajs/react';
import { FileUp, UserPlus } from 'lucide-react';

const tones = {
    pending: 'bg-slate-100 text-slate-700',
    processing: 'bg-amber-100 text-amber-800',
    completed: 'bg-green-100 text-green-800',
    failed: 'bg-red-100 text-red-800',
};

export default function Dashboard({
    userCount = 0,
    adminCount = 0,
    contactCount = 0,
    sharedContactCount = 0,
    recentImports = [],
}) {
    const stats = [
        { label: 'Users', value: userCount },
        { label: 'Admins', value: adminCount },
        { label: 'Contacts', value: contactCount },
        { label: 'Shared contacts', value: sharedContactCount },
    ];

    return (
        <AdminLayout>
            <Head title="Dashboard" />
            <div className="py-8">
                <div className="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h1 className="text-2xl font-semibold text-slate-900">Dashboard</h1>
                            <p className="mt-1 text-sm text-slate-600">Workspace totals for the last week of imports.</p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Link
                                href={route('tenant.admin.users.create')}
                                className="inline-flex cursor-pointer items-center gap-2 rounded-md bg-brand px-4 py-2 text-sm font-semibold text-brand-contrast transition-opacity duration-200 hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-brand focus:ring-offset-2"
                            >
                                <UserPlus className="h-4 w-4" aria-hidden="true" />
                                Add user
                            </Link>
                            <Link
                                href={route('tenant.admin.imports.create')}
                                className="inline-flex cursor-pointer items-center gap-2 rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-800 transition-colors duration-200 hover:border-brand hover:text-brand focus:outline-none focus:ring-2 focus:ring-brand focus:ring-offset-2"
                            >
                                <FileUp className="h-4 w-4" aria-hidden="true" />
                                Import CSV
                            </Link>
                        </div>
                    </div>

                    <dl className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        {stats.map((stat) => (
                            <div key={stat.label} className="rounded-lg bg-white p-5 shadow-sm">
                                <dt className="text-sm font-medium text-slate-600">{stat.label}</dt>
                                <dd className="mt-2 text-3xl font-semibold text-slate-900">{stat.value}</dd>
                            </div>
                        ))}
                    </dl>

                    <section className="rounded-lg bg-white p-5 shadow-sm">
                        <h2 className="text-base font-semibold text-slate-900">Imports in the last 7 days</h2>
                        <ul className="mt-4 divide-y divide-slate-100">
                            {recentImports.map((item) => (
                                <li key={item.status} className="flex items-center justify-between gap-3 py-3">
                                    <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ${tones[item.status] ?? tones.pending}`}>
                                        {item.label}
                                    </span>
                                    <span className="text-sm font-semibold text-slate-900">{item.count}</span>
                                </li>
                            ))}
                        </ul>
                    </section>
                </div>
            </div>
        </AdminLayout>
    );
}
