import AreaLayout from '@/Layouts/AreaLayout';
import { useAreaRoute } from '@/lib/areaRoute';
import { Head, Link, router } from '@inertiajs/react';
import { useEffect } from 'react';

const tones = {
    pending: 'bg-gray-100 text-gray-700',
    processing: 'bg-amber-100 text-amber-800',
    completed: 'bg-green-100 text-green-800',
    failed: 'bg-red-100 text-red-800',
};

export default function Show({ contactImport }) {
    const areaRoute = useAreaRoute();
    useEffect(() => {
        if (!contactImport.running) {
            return undefined;
        }

        // Reload just this import until the job finishes.
        const timer = window.setInterval(() => {
            router.reload({
                only: ['contactImport'],
                preserveScroll: true,
                preserveState: true,
            });
        }, 2000);

        return () => window.clearInterval(timer);
    }, [contactImport.running]);

    return (
        <AreaLayout>
            <Head title="Import contacts" />

            <div className="py-8">
                <div className="mx-auto max-w-5xl space-y-6 sm:px-6 lg:px-8">
                    <div className="space-y-4 bg-white p-6 shadow-sm sm:rounded-lg">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h1 className="text-xl font-semibold text-gray-900">
                                    {contactImport.original_filename}
                                </h1>
                                <p className="mt-1 text-sm text-gray-600">
                                    Started by {contactImport.user} on{' '}
                                    {contactImport.created_at}
                                </p>
                            </div>

                            <Status status={contactImport.status} />
                        </div>

                        {contactImport.running && (
                            <div>
                                <div className="h-2 overflow-hidden rounded bg-gray-100">
                                    <div className="h-full w-1/3 animate-pulse bg-brand" />
                                </div>
                                <p className="mt-2 text-sm text-gray-600">
                                    {contactImport.status === 'pending'
                                        ? 'Waiting to start.'
                                        : `Working through the file. ${contactImport.imported_count} imported, ${contactImport.skipped_count} skipped so far.`}
                                </p>
                            </div>
                        )}

                        {contactImport.status === 'failed' && contactImport.error_message && (
                            <p className="text-sm text-red-600">
                                {contactImport.error_message}
                            </p>
                        )}

                        <dl className="grid grid-cols-3 gap-4 text-sm">
                            <Count label="Rows" value={contactImport.total_rows} />
                            <Count label="Imported" value={contactImport.imported_count} />
                            <Count label="Skipped" value={contactImport.skipped_count} />
                        </dl>

                        <Link
                            href={areaRoute('contacts.index')}
                            className="inline-flex text-sm font-medium text-brand hover:text-accent"
                        >
                            Back to contacts
                        </Link>
                    </div>

                    {contactImport.status === 'completed' &&
                        contactImport.skipped_count === 0 && (
                            <p className="text-sm text-gray-600">
                                Every row was imported.
                            </p>
                        )}

                    {contactImport.skips.length > 0 && (
                        <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                            <div className="overflow-x-auto">
                                <table className="min-w-full divide-y divide-gray-200 text-sm">
                                    <thead className="bg-gray-50 text-left text-xs uppercase tracking-wider text-gray-500">
                                        <tr>
                                            <th className="px-6 py-3 font-medium">Row</th>
                                            <th className="px-6 py-3 font-medium">Reason</th>
                                            <th className="px-6 py-3 font-medium">Values</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-200 bg-white">
                                        {contactImport.skips.map((skip) => (
                                            <tr key={skip.id}>
                                                <td className="px-6 py-4 text-gray-700">
                                                    {skip.row_number}
                                                </td>
                                                <td className="px-6 py-4 text-gray-900">
                                                    {skip.reason}
                                                </td>
                                                <td className="px-6 py-4 text-gray-700">
                                                    <Values values={skip.values} />
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {contactImport.unlisted_skips > 0 && (
                                <p className="border-t border-gray-200 px-6 py-3 text-sm text-gray-600">
                                    and {contactImport.unlisted_skips} more not listed
                                </p>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </AreaLayout>
    );
}

function Status({ status }) {
    const label = status.charAt(0).toUpperCase() + status.slice(1);

    return (
        <span
            className={
                'inline-flex rounded-full px-2 py-0.5 text-xs font-medium ' +
                (tones[status] ?? tones.pending)
            }
        >
            {label}
        </span>
    );
}

function Count({ label, value }) {
    return (
        <div>
            <dt className="text-gray-500">{label}</dt>
            <dd className="mt-1 text-lg font-semibold text-gray-900">{value}</dd>
        </div>
    );
}

function Values({ values }) {
    const entries = Object.entries(values ?? {});

    if (entries.length === 0) {
        return '—';
    }

    return (
        <span className="flex flex-col gap-1">
            {entries.map(([key, value]) => (
                <span key={key}>
                    <span className="font-medium text-gray-500">{key}: </span>
                    {value === '' ? '—' : value}
                </span>
            ))}
        </span>
    );
}
