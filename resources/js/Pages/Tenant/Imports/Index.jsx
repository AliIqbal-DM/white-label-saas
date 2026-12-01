import ListRegion from '@/Components/ListRegion';
import PageHeader from '@/Components/PageHeader';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import StatusBadge from '@/Components/StatusBadge';
import AreaLayout from '@/Layouts/AreaLayout';
import { useAreaRoute } from '@/lib/areaRoute';
import { useListState } from '@/lib/useListState';
import { Head, Link } from '@inertiajs/react';

export default function Index({ imports }) {
    const areaRoute = useAreaRoute();
    const list = useListState(imports.data.length);

    return (
        <AreaLayout>
            <Head title="Imports" />

            <div className="ui-page">
                <PageHeader
                    title="Imports"
                    description="CSV files brought into this workspace."
                    actions={
                        <Link
                            href={areaRoute('imports.create')}
                            className="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-md bg-brand px-4 text-sm font-semibold text-brand-contrast transition-opacity duration-200 hover:opacity-90 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                        >
                            Import CSV
                        </Link>
                    }
                />

                <div className="ui-card">
                    <ListRegion
                        status={list.status}
                        onRetry={list.retry}
                        brand
                        emptyTitle="No imports yet"
                        emptyMessage="Upload a CSV file to add contacts."
                        emptyAction={{ label: 'Import CSV', href: areaRoute('imports.create'), brand: true }}
                    >
                        <ResponsiveTable
                            caption="Imports"
                            rows={imports.data}
                            rowKey={(item) => item.id}
                            columns={[
                                {
                                    key: 'file',
                                    header: 'File',
                                    cell: (item) => (
                                        <Link
                                            href={areaRoute('imports.show', item.id)}
                                            className="font-medium text-brand hover:text-accent focus:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                                        >
                                            {item.original_filename}
                                        </Link>
                                    ),
                                },
                                {
                                    key: 'status',
                                    header: 'Status',
                                    cell: (item) => <StatusBadge status={item.status} />,
                                },
                                { key: 'imported', header: 'Imported', cell: (item) => item.imported_count },
                                { key: 'skipped', header: 'Skipped', cell: (item) => item.skipped_count },
                                { key: 'user', header: 'Started by', cell: (item) => item.user },
                                { key: 'when', header: 'When', cell: (item) => item.created_at },
                            ]}
                        />
                    </ListRegion>
                    {list.status === 'ready' && <Pagination links={imports.links} brand />}
                </div>
            </div>
        </AreaLayout>
    );
}
