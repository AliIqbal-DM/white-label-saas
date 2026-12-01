import AuditTabs from '@/Components/AuditTabs';
import TextInput from '@/Components/TextInput';
import CentralLayout from '@/Layouts/CentralLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';

export default function Index({ logs, filters, tenants }) {
    const { data, setData, get, processing } = useForm({
        tenant: filters.tenant ?? '',
        context: filters.context ?? 'all',
        status: filters.status ?? 'all',
        search: filters.search ?? '',
    });

    const apply = (next) => {
        const query = { ...data, ...next };

        setData(query);
        router.get(route('central.impersonations.index'), query, {
            preserveState: true,
            replace: true,
        });
    };

    const submit = (event) => {
        event.preventDefault();

        get(route('central.impersonations.index'), {
            preserveState: true,
            replace: true,
        });
    };

    return (
        <CentralLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800">
                    Audit log
                </h2>
            }
        >
            <Head title="Audit log" />

            <div className="py-12">
                <div className="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
                    <AuditTabs current="impersonation" />

                    <form
                        onSubmit={submit}
                        className="flex flex-col gap-3 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:rounded-lg"
                    >
                        <select
                            value={data.tenant}
                            onChange={(event) =>
                                apply({ tenant: event.target.value })
                            }
                            aria-label="Tenant"
                            className="rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        >
                            <option value="">All tenants</option>
                            {tenants.map((tenant) => (
                                <option key={tenant.id} value={tenant.id}>
                                    {tenant.name}
                                </option>
                            ))}
                        </select>

                        <select
                            value={data.context}
                            onChange={(event) =>
                                apply({ context: event.target.value })
                            }
                            aria-label="Context"
                            className="rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        >
                            <option value="all">All contexts</option>
                            <option value="central">Central</option>
                            <option value="tenant">Tenant</option>
                        </select>

                        <select
                            value={data.status}
                            onChange={(event) =>
                                apply({ status: event.target.value })
                            }
                            aria-label="Status"
                            className="rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        >
                            <option value="all">All statuses</option>
                            <option value="open">Open</option>
                            <option value="ended">Ended</option>
                        </select>

                        <TextInput
                            value={data.search}
                            onChange={(event) =>
                                setData('search', event.target.value)
                            }
                            placeholder="Search name or email"
                            aria-label="Search impersonator or target"
                            className="w-full"
                        />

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
                                        <th className="px-4 py-3 font-medium">
                                            Started
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Ended
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Duration
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Real actor
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Who
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Whom
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Tenant
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Context
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Depth
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            How it ended
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            IP address
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-200 bg-white">
                                    {logs.data.length === 0 && (
                                        <tr>
                                            <td
                                                colSpan="11"
                                                className="px-4 py-8 text-center text-gray-500"
                                            >
                                                No impersonations match.
                                            </td>
                                        </tr>
                                    )}

                                    {logs.data.map((log) => (
                                        <tr key={log.id}>
                                            <td className="whitespace-nowrap px-4 py-4 text-gray-700">
                                                {log.started_at}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-4">
                                                {log.open ? (
                                                    <span className="inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800">
                                                        {log.ended_label}
                                                    </span>
                                                ) : (
                                                    <span className="text-gray-700">
                                                        {log.ended_at}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-4 text-gray-700">
                                                {log.duration ?? '—'}
                                            </td>
                                            <td className="px-4 py-4">
                                                {log.real_actor_name ? (
                                                    <>
                                                        <div className="font-medium text-gray-900">
                                                            {log.real_actor_name}
                                                        </div>
                                                        <div className="break-all text-gray-500">
                                                            {log.real_actor_email}
                                                        </div>
                                                        {log.real_actor_label && (
                                                            <div className="mt-1">
                                                                <Badge>
                                                                    {log.real_actor_label}
                                                                </Badge>
                                                            </div>
                                                        )}
                                                    </>
                                                ) : (
                                                    <span className="text-gray-500">—</span>
                                                )}
                                            </td>
                                            <td className={`px-4 py-4 ${log.via ? 'border-l-4 border-amber-300' : ''}`}>
                                                {log.via && (
                                                    <div className="mb-1 break-words text-xs text-gray-600">
                                                        {log.via}
                                                    </div>
                                                )}
                                                <div className="font-medium text-gray-900">
                                                    {log.impersonator_name}
                                                </div>
                                                <div className="text-gray-500">
                                                    {log.impersonator_email}
                                                </div>
                                                <div className="mt-1">
                                                    <Badge>
                                                        {log.impersonator_label}
                                                    </Badge>
                                                </div>
                                            </td>
                                            <td className="px-4 py-4">
                                                <div className="font-medium text-gray-900">
                                                    {log.target_name}
                                                </div>
                                                <div className="mt-1">
                                                    <Badge>
                                                        {log.target_role_label}
                                                    </Badge>
                                                </div>
                                            </td>
                                            <td className="px-4 py-4">
                                                <div className="text-gray-900">
                                                    {log.tenant_name}
                                                </div>
                                                <div className="text-xs text-gray-500">
                                                    {log.tenant_id}
                                                </div>
                                            </td>
                                            <td className="px-4 py-4">
                                                <Badge>{log.context_label}</Badge>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-4 text-gray-700">
                                                {log.depth}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-4 text-gray-700">
                                                {log.ended_reason_label ?? '—'}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-4 text-gray-700">
                                                {log.ip_address ?? '—'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <Pagination links={logs.links} />
                    </div>
                </div>
            </div>
        </CentralLayout>
    );
}

function Badge({ children }) {
    return (
        <span className="inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700">
            {children}
        </span>
    );
}

function Pagination({ links }) {
    if (!links || links.length <= 3) {
        return null;
    }

    return (
        <nav
            className="flex flex-wrap gap-1 border-t border-gray-200 px-6 py-3"
            aria-label="Pagination"
        >
            {links.map((link, index) =>
                link.url ? (
                    <Link
                        key={index}
                        href={link.url}
                        preserveScroll
                        preserveState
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
