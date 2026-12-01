import ListRegion from '@/Components/ListRegion';
import PageHeader from '@/Components/PageHeader';
import ResponsiveTable from '@/Components/ResponsiveTable';
import StatusBadge from '@/Components/StatusBadge';
import AreaLayout from '@/Layouts/AreaLayout';
import { useAreaRoute } from '@/lib/areaRoute';
import { useListState } from '@/lib/useListState';
import { Head, Link, router } from '@inertiajs/react';
import { useEffect } from 'react';

export default function Show({ contactImport }) {
    const areaRoute = useAreaRoute();
    const list = useListState(contactImport.skips.length);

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

    const showReport =
        list.status === 'loading' ||
        list.status === 'error' ||
        contactImport.skips.length > 0 ||
        contactImport.status === 'completed';

    return (
        <AreaLayout>
            <Head title="Import contacts" />

            <div className="ui-page max-w-5xl">
                <PageHeader
                    title={contactImport.original_filename}
                    description={`Started by ${contactImport.user} on ${contactImport.created_at}`}
                    actions={<StatusBadge status={contactImport.status} />}
                />

                <div className="ui-card space-y-4 p-4 sm:p-6">
                    {contactImport.running && (
                        <div>
                            <div className="h-2 overflow-hidden rounded bg-surface-muted">
                                <div className="h-full w-1/3 animate-pulse bg-brand motion-reduce:animate-none" />
                            </div>
                            <p className="mt-2 text-sm text-muted">
                                {contactImport.status === 'pending'
                                    ? 'Waiting to start.'
                                    : `Working through the file. ${contactImport.imported_count} imported, ${contactImport.skipped_count} skipped so far.`}
                            </p>
                        </div>
                    )}

                    {contactImport.status === 'failed' && contactImport.error_message && (
                        <p role="alert" className="text-sm text-danger-foreground">
                            {contactImport.error_message}
                        </p>
                    )}

                    <dl className="grid grid-cols-1 gap-4 text-sm sm:grid-cols-3">
                        <Count label="Rows" value={contactImport.total_rows} />
                        <Count label="Imported" value={contactImport.imported_count} />
                        <Count label="Skipped" value={contactImport.skipped_count} />
                    </dl>

                    <Link
                        href={areaRoute('contacts.index')}
                        className="inline-flex min-h-11 items-center text-sm font-medium text-brand hover:text-accent focus:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                    >
                        Back to contacts
                    </Link>
                </div>

                {showReport && (
                    <div className="ui-card">
                        <ListRegion
                            status={list.status}
                            onRetry={list.retry}
                            brand
                            emptyTitle="No skipped rows"
                            emptyMessage="Every row was imported."
                        >
                            <ResponsiveTable
                                caption="Skipped rows"
                                rows={contactImport.skips}
                                rowKey={(skip) => skip.id}
                                columns={[
                                    { key: 'row', header: 'Row', cell: (skip) => skip.row_number },
                                    { key: 'reason', header: 'Reason', cell: (skip) => skip.reason },
                                    {
                                        key: 'values',
                                        header: 'Values',
                                        cell: (skip) => <Values values={skip.values} />,
                                    },
                                ]}
                            />
                        </ListRegion>
                        {contactImport.unlisted_skips > 0 && list.status === 'ready' && (
                            <p className="border-t border-border px-4 py-3 text-sm text-muted sm:px-6">
                                and {contactImport.unlisted_skips} more not listed
                            </p>
                        )}
                    </div>
                )}
            </div>
        </AreaLayout>
    );
}

function Count({ label, value }) {
    return (
        <div>
            <dt className="text-muted">{label}</dt>
            <dd className="mt-1 text-lg font-semibold text-text">{value}</dd>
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
                <span key={key} className="break-words">
                    <span className="font-medium text-muted">{key}: </span>
                    {value === '' ? '—' : value}
                </span>
            ))}
        </span>
    );
}
