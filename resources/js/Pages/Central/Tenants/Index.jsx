import InputLabel from '@/Components/InputLabel';
import ListRegion from '@/Components/ListRegion';
import PageHeader from '@/Components/PageHeader';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge from '@/Components/StatusBadge';
import TextInput from '@/Components/TextInput';
import CentralLayout from '@/Layouts/CentralLayout';
import { useListState } from '@/lib/useListState';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Star } from 'lucide-react';

const selectClass =
    'min-h-11 rounded-md border-border bg-surface text-sm text-text shadow-sm focus:border-focus focus:outline-none focus-visible:ring-2 focus-visible:ring-focus';

export default function Index({ tenants, filters, abilities }) {
    const { data, setData, get, processing } = useForm({
        search: filters.search ?? '',
        status: filters.status ?? 'all',
    });
    const filtered = (filters.search ?? '') !== '' || (filters.status ?? 'all') !== 'all';
    const list = useListState(tenants.data.length);

    const submit = (event) => {
        event.preventDefault();

        get(route('central.tenants.index'), {
            preserveState: true,
            replace: true,
        });
    };

    const clear = () => {
        setData({ search: '', status: 'all' });
        router.get(
            route('central.tenants.index'),
            { search: '', status: 'all' },
            { preserveState: true, replace: true },
        );
    };

    return (
        <CentralLayout>
            <Head title="Tenants" />

            <div className="ui-page">
                <PageHeader
                    title="Tenants"
                    description="Every workspace on this platform."
                    actions={
                        abilities.create && (
                            <Link
                                href={route('central.tenants.create')}
                                className="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-md bg-primary px-4 text-sm font-semibold text-white transition-colors duration-200 hover:opacity-90 focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                            >
                                New tenant
                            </Link>
                        )
                    }
                />

                <form onSubmit={submit} className="ui-card flex flex-col gap-3 p-4 sm:flex-row sm:items-end">
                    <div className="min-w-0 flex-1">
                        <InputLabel htmlFor="tenant-search" value="Search" />
                        <TextInput
                            id="tenant-search"
                            value={data.search}
                            onChange={(event) => setData('search', event.target.value)}
                            placeholder="Name, id, or domain"
                            className="mt-1 w-full"
                        />
                    </div>

                    <div>
                        <InputLabel htmlFor="tenant-status" value="Status" />
                        <select
                            id="tenant-status"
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
                            className={`mt-1 ${selectClass}`}
                        >
                            <option value="all">All</option>
                            <option value="active">Active</option>
                            <option value="suspended">Suspended</option>
                            <option value="provisioning">Provisioning</option>
                            <option value="failed">Failed</option>
                        </select>
                    </div>

                    <SecondaryButton type="submit" processing={processing}>
                        Search
                    </SecondaryButton>
                </form>

                <div className="ui-card">
                    <ListRegion
                        status={list.status}
                        onRetry={list.retry}
                        emptyTitle={filtered ? 'No tenants match these filters' : 'No tenants yet'}
                        emptyMessage={
                            filtered
                                ? 'Try a different name, id, domain or status.'
                                : 'Create a tenant to get started.'
                        }
                        emptyAction={
                            filtered
                                ? { label: 'Clear filters', onClick: clear }
                                : abilities.create
                                  ? { label: 'New tenant', href: route('central.tenants.create') }
                                  : undefined
                        }
                    >
                        <ResponsiveTable
                            caption="Tenants"
                            rows={tenants.data}
                            rowKey={(tenant) => tenant.id}
                            columns={[
                                {
                                    key: 'name',
                                    header: 'Name',
                                    cell: (tenant) => (
                                        <>
                                            <Link
                                                href={route('central.tenants.show', tenant.id)}
                                                className="font-medium text-text underline-offset-2 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                                            >
                                                {tenant.name}
                                            </Link>
                                            <div className="text-xs text-muted">{tenant.id}</div>
                                        </>
                                    ),
                                },
                                {
                                    key: 'status',
                                    header: 'Status',
                                    cell: (tenant) => <StatusBadge status={tenant.status} />,
                                },
                                {
                                    key: 'domains',
                                    header: 'Domains',
                                    cell: (tenant) =>
                                        tenant.domains.map((domain) => (
                                            <div key={domain.id} className="break-all">
                                                {domain.is_primary && (
                                                    <Star
                                                        className="me-1 inline h-3.5 w-3.5 text-warning"
                                                        aria-label="Primary domain"
                                                    />
                                                )}
                                                {domain.domain}
                                            </div>
                                        )),
                                },
                                {
                                    key: 'users',
                                    header: 'Users',
                                    cell: (tenant) => tenant.users_count ?? '—',
                                },
                                {
                                    key: 'created',
                                    header: 'Created',
                                    cell: (tenant) => tenant.created_at,
                                },
                                {
                                    key: 'actions',
                                    header: 'Actions',
                                    cell: (tenant) => (
                                        <div className="flex flex-wrap gap-x-4">
                                            <Link
                                                href={route('central.tenants.show', tenant.id)}
                                                className="inline-flex min-h-11 items-center font-medium text-info hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                                            >
                                                View
                                            </Link>
                                            {abilities.update && (
                                                <Link
                                                    href={route('central.tenants.edit', tenant.id)}
                                                    className="inline-flex min-h-11 items-center font-medium text-info hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                                                >
                                                    Edit
                                                </Link>
                                            )}
                                        </div>
                                    ),
                                },
                            ]}
                        />
                    </ListRegion>
                    {list.status === 'ready' && <Pagination links={tenants.links} />}
                </div>
            </div>
        </CentralLayout>
    );
}
