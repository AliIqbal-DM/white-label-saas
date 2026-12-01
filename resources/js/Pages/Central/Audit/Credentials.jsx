import AuditTabs from '@/Components/AuditTabs';
import CentralLayout from '@/Layouts/CentralLayout';
import { Head, Link } from '@inertiajs/react';

export default function Credentials({ events }) {
    return (
        <CentralLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800">
                    Audit log
                </h2>
            }
        >
            <Head title="Credential access" />

            <div className="py-12">
                <div className="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
                    <AuditTabs current="credentials" />

                    <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-gray-200 text-sm">
                                <thead className="bg-gray-50 text-left text-xs uppercase tracking-wider text-gray-500">
                                    <tr>
                                        <th className="px-4 py-3 font-medium">
                                            When
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Action
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Who
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Tenant
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Subject
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            IP address
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-200 bg-white">
                                    {events.data.length === 0 && (
                                        <tr>
                                            <td
                                                colSpan="6"
                                                className="px-4 py-8 text-center text-gray-600"
                                            >
                                                No credential access yet.
                                            </td>
                                        </tr>
                                    )}

                                    {events.data.map((event) => (
                                        <tr key={event.id}>
                                            <td className="whitespace-nowrap px-4 py-4 text-gray-700">
                                                {event.created_at}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-4">
                                                <span className="inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-800">
                                                    {event.action_label}
                                                </span>
                                            </td>
                                            <td className="px-4 py-4">
                                                <div className="font-medium text-gray-900">
                                                    {event.actor_name}
                                                </div>
                                                <div className="break-all text-gray-600">
                                                    {event.actor_email}
                                                </div>
                                            </td>
                                            <td className="px-4 py-4">
                                                <div className="text-gray-900">
                                                    {event.tenant_name}
                                                </div>
                                                <div className="text-xs text-gray-600">
                                                    {event.tenant_id}
                                                </div>
                                            </td>
                                            <td className="break-all px-4 py-4 text-gray-700">
                                                {event.subject ?? '—'}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-4 text-gray-700">
                                                {event.ip_address ?? '—'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <Pagination links={events.links} />
                    </div>
                </div>
            </div>
        </CentralLayout>
    );
}

function Pagination({ links }) {
    if (!links || links.length <= 3) {
        return null;
    }

    return (
        <nav
            className="flex flex-wrap gap-1 border-t border-gray-200 px-4 py-3 sm:px-6"
            aria-label="Pagination"
        >
            {links.map((link, index) =>
                link.url ? (
                    <Link
                        key={index}
                        href={link.url}
                        preserveScroll
                        className={
                            'cursor-pointer rounded px-3 py-1 text-sm transition-colors duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 ' +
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
