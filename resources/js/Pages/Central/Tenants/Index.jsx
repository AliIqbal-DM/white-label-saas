import TextInput from '@/Components/TextInput';
import CentralLayout from '@/Layouts/CentralLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';

export default function Index({ tenants, filters, abilities }) {
    const { data, setData, get, processing } = useForm({
        search: filters.search ?? '',
        status: filters.status ?? 'all',
    });

    const submit = (event) => {
        event.preventDefault();

        get(route('central.tenants.index'), {
            preserveState: true,
            replace: true,
        });
    };

    return (
        <CentralLayout
            header={
                <div className="flex items-center justify-between gap-4">
                    <h2 className="text-xl font-semibold leading-tight text-gray-800">
                        Tenants
                    </h2>

                    {abilities.create && (
                        <Link
                            href={route('central.tenants.create')}
                            className="inline-flex items-center rounded-md border border-transparent bg-gray-800 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-gray-700 focus:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
                        >
                            New tenant
                        </Link>
                    )}
                </div>
            }
        >
            <Head title="Tenants" />

            <div className="py-12">
                <div className="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                    <form
                        onSubmit={submit}
                        className="flex flex-col gap-3 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:rounded-lg"
                    >
                        <TextInput
                            value={data.search}
                            onChange={(event) =>
                                setData('search', event.target.value)
                            }
                            placeholder="Search name, id, or domain"
                            aria-label="Search tenants"
                            className="w-full"
                        />

                        <select
                            value={data.status}
                            onChange={(event) => {
                                const status = event.target.value;
                                setData('status', status);
                                router.get(
                                    route('central.tenants.index'),
                                    { search: data.search, status },
                                    { preserveState: true, replace: true },
                                );
                            }}
                            aria-label="Status"
                            className="rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        >
                            <option value="all">All</option>
                            <option value="active">Active</option>
                            <option value="suspended">Suspended</option>
                            <option value="provisioning">Provisioning</option>
                            <option value="failed">Failed</option>
                        </select>

                        <button
                            type="submit"
                            disabled={processing}
                            className="inline-flex items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 disabled:opacity-25"
                        >
                            Search
                        </button>
                    </form>

                    <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-gray-200 text-sm">
                                <thead className="bg-gray-50 text-left text-xs uppercase tracking-wider text-gray-500">
                                    <tr>
                                        <th className="px-6 py-3 font-medium">
                                            Name
                                        </th>
                                        <th className="px-6 py-3 font-medium">
                                            Status
                                        </th>
                                        <th className="px-6 py-3 font-medium">
                                            Domains
                                        </th>
                                        <th className="px-6 py-3 font-medium">
                                            Users
                                        </th>
                                        <th className="px-6 py-3 font-medium">
                                            Created
                                        </th>
                                        <th className="px-6 py-3 font-medium">
                                            Actions
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-200 bg-white">
                                    {tenants.data.length === 0 && (
                                        <tr>
                                            <td
                                                colSpan="6"
                                                className="px-6 py-8 text-center text-gray-500"
                                            >
                                                No tenants match.
                                            </td>
                                        </tr>
                                    )}

                                    {tenants.data.map((tenant) => (
                                        <tr key={tenant.id}>
                                            <td className="px-6 py-4">
                                                <Link
                                                    href={route(
                                                        'central.tenants.show',
                                                        tenant.id,
                                                    )}
                                                    className="font-medium text-gray-900 hover:underline"
                                                >
                                                    {tenant.name}
                                                </Link>
                                                <div className="text-xs text-gray-500">
                                                    {tenant.id}
                                                </div>
                                            </td>
                                            <td className="px-6 py-4">
                                                <StatusBadge
                                                    status={tenant.status}
                                                />
                                            </td>
                                            <td className="px-6 py-4 text-gray-700">
                                                {tenant.domains.map(
                                                    (domain) => (
                                                        <div key={domain.id}>
                                                            {domain.is_primary && (
                                                                <span
                                                                    title="Primary"
                                                                    aria-label="Primary domain"
                                                                >
                                                                    ★{' '}
                                                                </span>
                                                            )}
                                                            {domain.domain}
                                                        </div>
                                                    ),
                                                )}
                                            </td>
                                            <td className="px-6 py-4 text-gray-700">
                                                {tenant.users_count ?? '—'}
                                            </td>
                                            <td className="px-6 py-4 text-gray-700">
                                                {tenant.created_at}
                                            </td>
                                            <td className="space-x-3 px-6 py-4">
                                                <Link
                                                    href={route(
                                                        'central.tenants.show',
                                                        tenant.id,
                                                    )}
                                                    className="text-indigo-600 hover:text-indigo-800"
                                                >
                                                    View
                                                </Link>
                                                {abilities.update && (
                                                    <Link
                                                        href={route(
                                                            'central.tenants.edit',
                                                            tenant.id,
                                                        )}
                                                        className="text-indigo-600 hover:text-indigo-800"
                                                    >
                                                        Edit
                                                    </Link>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <Pagination links={tenants.links} />
                    </div>
                </div>
            </div>
        </CentralLayout>
    );
}

const statusStyles = {
    active: 'bg-green-100 text-green-800',
    suspended: 'bg-amber-100 text-amber-800',
    provisioning: 'bg-sky-100 text-sky-900',
    failed: 'bg-red-100 text-red-800',
};

const statusLabels = {
    active: 'Active',
    suspended: 'Suspended',
    provisioning: 'Provisioning',
    failed: 'Failed',
};

function StatusBadge({ status }) {
    return (
        <span
            className={
                'inline-flex rounded-full px-2 py-0.5 text-xs font-medium ' +
                (statusStyles[status] ?? 'bg-gray-100 text-gray-700')
            }
        >
            {statusLabels[status] ?? status}
        </span>
    );
}

function Pagination({ links }) {
    if (links.length <= 3) {
        return null;
    }

    return (
        <nav className="flex flex-wrap gap-1 border-t border-gray-200 px-6 py-3">
            {links.map((link, index) =>
                link.url ? (
                    <Link
                        key={index}
                        href={link.url}
                        preserveScroll
                        className={
                            'rounded px-3 py-1 text-sm ' +
                            (link.active
                                ? 'bg-gray-800 text-white'
                                : 'text-gray-700 hover:bg-gray-100')
                        }
                        dangerouslySetInnerHTML={{ __html: link.label }}
                    />
                ) : (
                    <span
                        key={index}
                        className="rounded px-3 py-1 text-sm text-gray-400"
                        dangerouslySetInnerHTML={{ __html: link.label }}
                    />
                ),
            )}
        </nav>
    );
}
