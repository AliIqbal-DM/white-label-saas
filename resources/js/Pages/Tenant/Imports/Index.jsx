import AreaLayout from '@/Layouts/AreaLayout';
import { useAreaRoute } from '@/lib/areaRoute';
import { Head, Link } from '@inertiajs/react';

const tones = {
    pending: 'bg-gray-100 text-gray-700',
    processing: 'bg-amber-100 text-amber-800',
    completed: 'bg-green-100 text-green-800',
    failed: 'bg-red-100 text-red-800',
};

export default function Index({ imports }) {
    const areaRoute = useAreaRoute();
    return (
        <AreaLayout>
            <Head title="Imports" />

            <div className="py-8">
                <div className="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        <h1 className="text-xl font-semibold text-gray-900">
                            Imports
                        </h1>

                        <Link
                            href={areaRoute('imports.create')}
                            className="inline-flex items-center rounded-md bg-brand px-4 py-2 text-xs font-semibold uppercase tracking-widest text-brand-contrast hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-brand focus:ring-offset-2"
                        >
                            Import CSV
                        </Link>
                    </div>

                    <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-gray-200 text-sm">
                                <thead className="bg-gray-50 text-left text-xs uppercase tracking-wider text-gray-500">
                                    <tr>
                                        <th className="px-6 py-3 font-medium">File</th>
                                        <th className="px-6 py-3 font-medium">Status</th>
                                        <th className="px-6 py-3 font-medium">Imported</th>
                                        <th className="px-6 py-3 font-medium">Skipped</th>
                                        <th className="px-6 py-3 font-medium">Started by</th>
                                        <th className="px-6 py-3 font-medium">When</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-200 bg-white">
                                    {imports.data.length === 0 && (
                                        <tr>
                                            <td
                                                colSpan="6"
                                                className="px-6 py-8 text-center text-gray-500"
                                            >
                                                No imports yet.
                                            </td>
                                        </tr>
                                    )}

                                    {imports.data.map((item) => (
                                        <tr key={item.id}>
                                            <td className="px-6 py-4 font-medium text-gray-900">
                                                <Link
                                                    href={areaRoute('imports.show', item.id)}
                                                    className="text-brand hover:text-accent"
                                                >
                                                    {item.original_filename}
                                                </Link>
                                            </td>
                                            <td className="px-6 py-4">
                                                <span
                                                    className={
                                                        'inline-flex rounded-full px-2 py-0.5 text-xs font-medium ' +
                                                        (tones[item.status] ?? tones.pending)
                                                    }
                                                >
                                                    {item.status.charAt(0).toUpperCase() +
                                                        item.status.slice(1)}
                                                </span>
                                            </td>
                                            <td className="px-6 py-4 text-gray-700">
                                                {item.imported_count}
                                            </td>
                                            <td className="px-6 py-4 text-gray-700">
                                                {item.skipped_count}
                                            </td>
                                            <td className="px-6 py-4 text-gray-700">
                                                {item.user}
                                            </td>
                                            <td className="px-6 py-4 text-gray-700">
                                                {item.created_at}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <Pagination links={imports.links} />
                    </div>
                </div>
            </div>
        </AreaLayout>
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
                                ? 'bg-brand text-brand-contrast'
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
