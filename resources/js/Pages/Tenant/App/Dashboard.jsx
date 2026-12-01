import ListRegion from '@/Components/ListRegion';
import PageHeader from '@/Components/PageHeader';
import StatusBadge from '@/Components/StatusBadge';
import AppLayout from '@/Layouts/AppLayout';
import { useAreaRoute } from '@/lib/areaRoute';
import { useListState } from '@/lib/useListState';
import { Head, Link } from '@inertiajs/react';
import { FileUp, UserPlus } from 'lucide-react';

export default function Dashboard({ myContactCount = 0, sharedWithMeCount = 0, recentImports = [] }) {
    const areaRoute = useAreaRoute();
    const list = useListState(recentImports.length);

    return (
        <AppLayout>
            <Head title="Home" />
            <div className="ui-page">
                <PageHeader
                    title="Home"
                    description="Your contacts and the files you have imported."
                    actions={
                        <>
                            <Link
                                href={areaRoute('contacts.create')}
                                className="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md bg-brand px-4 text-sm font-semibold text-brand-contrast transition-opacity duration-200 hover:opacity-90 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                            >
                                <UserPlus className="h-4 w-4" aria-hidden="true" />
                                Add contact
                            </Link>
                            <Link
                                href={areaRoute('imports.create')}
                                className="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-border bg-surface px-4 text-sm font-semibold text-text transition-colors duration-200 hover:border-accent hover:text-accent focus:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2"
                            >
                                <FileUp className="h-4 w-4" aria-hidden="true" />
                                Import CSV
                            </Link>
                        </>
                    }
                />

                <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div className="ui-card border-t-4 border-accent p-5">
                        <dt className="text-sm font-medium text-muted">My contacts</dt>
                        <dd className="mt-2 text-3xl font-semibold text-text">{myContactCount}</dd>
                    </div>
                    <div className="ui-card border-t-4 border-brand p-5">
                        <dt className="text-sm font-medium text-muted">Shared with me</dt>
                        <dd className="mt-2 text-3xl font-semibold text-text">{sharedWithMeCount}</dd>
                    </div>
                </dl>

                <section className="ui-card p-5">
                    <h2 className="text-base font-semibold text-text">My recent imports</h2>
                    <div className="mt-4">
                        <ListRegion
                            status={list.status}
                            onRetry={list.retry}
                            brand
                            emptyTitle="No imports yet"
                            emptyMessage="You have not imported a file yet."
                            emptyAction={{ label: 'Import CSV', href: areaRoute('imports.create'), brand: true }}
                        >
                            <ul className="divide-y divide-border">
                                {recentImports.map((item) => (
                                    <li key={item.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                        <Link
                                            href={areaRoute('imports.show', item.id)}
                                            className="cursor-pointer text-sm font-medium text-brand transition-colors duration-200 hover:text-accent focus:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                                        >
                                            {item.original_filename}
                                        </Link>
                                        <span className="flex items-center gap-3">
                                            <StatusBadge status={item.status} />
                                            <span className="text-xs text-muted">{item.created_at}</span>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </ListRegion>
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}
