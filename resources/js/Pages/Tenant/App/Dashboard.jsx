import AppLayout from '@/Layouts/AppLayout';
import { useAreaRoute } from '@/lib/areaRoute';
import { Head, Link } from '@inertiajs/react';
import { FileUp, UserPlus } from 'lucide-react';

const tones = {
    pending: 'bg-slate-100 text-slate-700',
    processing: 'bg-amber-100 text-amber-800',
    completed: 'bg-green-100 text-green-800',
    failed: 'bg-red-100 text-red-800',
};

const labels = {
    pending: 'Pending',
    processing: 'Processing',
    completed: 'Completed',
    failed: 'Failed',
};

export default function Dashboard({ myContactCount = 0, sharedWithMeCount = 0, recentImports = [] }) {
    const areaRoute = useAreaRoute();

    return (
        <AppLayout>
            <Head title="Home" />
            <div className="py-8">
                <div className="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h1 className="text-2xl font-semibold text-slate-900">Home</h1>
                            <p className="mt-1 text-sm text-slate-600">Your contacts and the files you have imported.</p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Link
                                href={areaRoute('contacts.create')}
                                className="inline-flex cursor-pointer items-center gap-2 rounded-md bg-brand px-4 py-2 text-sm font-semibold text-brand-contrast transition-opacity duration-200 hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-brand focus:ring-offset-2"
                            >
                                <UserPlus className="h-4 w-4" aria-hidden="true" />
                                Add contact
                            </Link>
                            <Link
                                href={areaRoute('imports.create')}
                                className="inline-flex cursor-pointer items-center gap-2 rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-800 transition-colors duration-200 hover:border-accent hover:text-accent focus:outline-none focus:ring-2 focus:ring-accent focus:ring-offset-2"
                            >
                                <FileUp className="h-4 w-4" aria-hidden="true" />
                                Import CSV
                            </Link>
                        </div>
                    </div>

                    <dl className="grid gap-4 sm:grid-cols-2">
                        <div className="rounded-lg border-t-4 border-accent bg-white p-5 shadow-sm">
                            <dt className="text-sm font-medium text-slate-600">My contacts</dt>
                            <dd className="mt-2 text-3xl font-semibold text-slate-900">{myContactCount}</dd>
                        </div>
                        <div className="rounded-lg border-t-4 border-brand bg-white p-5 shadow-sm">
                            <dt className="text-sm font-medium text-slate-600">Shared with me</dt>
                            <dd className="mt-2 text-3xl font-semibold text-slate-900">{sharedWithMeCount}</dd>
                        </div>
                    </dl>

                    <section className="rounded-lg bg-white p-5 shadow-sm">
                        <h2 className="text-base font-semibold text-slate-900">My recent imports</h2>
                        {recentImports.length === 0 ? (
                            <p className="mt-3 text-sm text-slate-600">You have not imported a file yet.</p>
                        ) : (
                            <ul className="mt-4 divide-y divide-slate-100">
                                {recentImports.map((item) => (
                                    <li key={item.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                        <Link
                                            href={areaRoute('imports.show', item.id)}
                                            className="cursor-pointer text-sm font-medium text-brand transition-colors duration-200 hover:text-accent focus:outline-none focus:ring-2 focus:ring-brand"
                                        >
                                            {item.original_filename}
                                        </Link>
                                        <span className="flex items-center gap-3">
                                            <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ${tones[item.status] ?? tones.pending}`}>
                                                {labels[item.status] ?? item.status}
                                            </span>
                                            <span className="text-xs text-slate-600">{item.created_at}</span>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>
            </div>
        </AppLayout>
    );
}
