import AuditTabs from '@/Components/AuditTabs';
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
import { Head, router, useForm } from '@inertiajs/react';

const selectClass =
    'min-h-11 w-full rounded-md border-border bg-surface text-sm text-text shadow-sm focus:border-focus focus:outline-none focus-visible:ring-2 focus-visible:ring-focus';

export default function Index({ logs, filters, tenants }) {
    const { data, setData, get, processing } = useForm({
        tenant: filters.tenant ?? '',
        context: filters.context ?? 'all',
        status: filters.status ?? 'all',
        search: filters.search ?? '',
    });
    const filtered =
        (filters.tenant ?? '') !== '' ||
        (filters.context ?? 'all') !== 'all' ||
        (filters.status ?? 'all') !== 'all' ||
        (filters.search ?? '') !== '';
    const list = useListState(logs.data.length);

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

    const clear = () => {
        const query = { tenant: '', context: 'all', status: 'all', search: '' };
        setData(query);
        router.get(route('central.impersonations.index'), query, {
            preserveState: true,
            replace: true,
        });
    };

    return (
        <CentralLayout>
            <Head title="Audit log" />

            <div className="ui-page">
                <PageHeader title="Audit log" description="Who signed in as someone else, and how that ended." />
                <AuditTabs current="impersonation" />

                <form onSubmit={submit} className="ui-card grid gap-3 p-4 md:grid-cols-2 xl:grid-cols-5">
                    <div>
                        <InputLabel htmlFor="audit-tenant" value="Tenant" />
                        <select
                            id="audit-tenant"
                            value={data.tenant}
                            onChange={(event) => apply({ tenant: event.target.value })}
                            className={`mt-1 ${selectClass}`}
                        >
                            <option value="">All tenants</option>
                            {tenants.map((tenant) => (
                                <option key={tenant.id} value={tenant.id}>
                                    {tenant.name}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <InputLabel htmlFor="audit-context" value="Context" />
                        <select
                            id="audit-context"
                            value={data.context}
                            onChange={(event) => apply({ context: event.target.value })}
                            className={`mt-1 ${selectClass}`}
                        >
                            <option value="all">All contexts</option>
                            <option value="central">Central</option>
                            <option value="tenant">Tenant</option>
                        </select>
                    </div>

                    <div>
                        <InputLabel htmlFor="audit-status" value="Status" />
                        <select
                            id="audit-status"
                            value={data.status}
                            onChange={(event) => apply({ status: event.target.value })}
                            className={`mt-1 ${selectClass}`}
                        >
                            <option value="all">All statuses</option>
                            <option value="open">Open</option>
                            <option value="ended">Ended</option>
                        </select>
                    </div>

                    <div className="md:col-span-2 xl:col-span-1">
                        <InputLabel htmlFor="audit-search" value="Search" />
                        <TextInput
                            id="audit-search"
                            value={data.search}
                            onChange={(event) => setData('search', event.target.value)}
                            placeholder="Name or email"
                            className="mt-1 w-full"
                        />
                    </div>

                    <div className="flex items-end">
                        <SecondaryButton type="submit" processing={processing} className="w-full">
                            Search
                        </SecondaryButton>
                    </div>
                </form>

                <div className="ui-card">
                    <ListRegion
                        status={list.status}
                        onRetry={list.retry}
                        emptyTitle={filtered ? 'No impersonations match these filters' : 'No impersonations yet'}
                        emptyMessage={
                            filtered
                                ? 'Try a different tenant, context, status or search.'
                                : 'Sessions appear here when someone signs in as another person.'
                        }
                        emptyAction={filtered ? { label: 'Clear filters', onClick: clear } : undefined}
                    >
                        <ResponsiveTable
                            caption="Impersonation log"
                            rows={logs.data}
                            rowKey={(log) => log.id}
                            columns={[
                                { key: 'started', header: 'Started', cell: (log) => log.started_at },
                                {
                                    key: 'ended',
                                    header: 'Ended',
                                    cell: (log) =>
                                        log.open ? (
                                            <StatusBadge status="open" label={log.ended_label} />
                                        ) : (
                                            log.ended_at
                                        ),
                                },
                                { key: 'duration', header: 'Duration', cell: (log) => log.duration ?? '—' },
                                {
                                    key: 'actor',
                                    header: 'Real actor',
                                    cell: (log) =>
                                        log.real_actor_name ? (
                                            <>
                                                <div className="font-medium">{log.real_actor_name}</div>
                                                <div className="break-all text-muted">{log.real_actor_email}</div>
                                                {log.real_actor_label && (
                                                    <div className="mt-1">
                                                        <StatusBadge tone="user" label={log.real_actor_label} />
                                                    </div>
                                                )}
                                            </>
                                        ) : (
                                            '—'
                                        ),
                                },
                                {
                                    key: 'who',
                                    header: 'Who',
                                    cell: (log) => (
                                        <div className={log.via ? 'border-l-4 border-warning ps-3' : ''}>
                                            {log.via && <div className="mb-1 break-words text-xs text-muted">{log.via}</div>}
                                            <div className="font-medium">{log.impersonator_name}</div>
                                            <div className="break-all text-muted">{log.impersonator_email}</div>
                                            <div className="mt-1">
                                                <StatusBadge tone="user" label={log.impersonator_label} />
                                            </div>
                                        </div>
                                    ),
                                },
                                {
                                    key: 'whom',
                                    header: 'Whom',
                                    cell: (log) => (
                                        <>
                                            <div className="font-medium">{log.target_name}</div>
                                            <div className="mt-1">
                                                <StatusBadge tone="user" label={log.target_role_label} />
                                            </div>
                                        </>
                                    ),
                                },
                                {
                                    key: 'tenant',
                                    header: 'Tenant',
                                    cell: (log) => (
                                        <>
                                            <div>{log.tenant_name}</div>
                                            <div className="text-xs text-muted">{log.tenant_id}</div>
                                        </>
                                    ),
                                },
                                {
                                    key: 'context',
                                    header: 'Context',
                                    cell: (log) => <StatusBadge tone="user" label={log.context_label} />,
                                },
                                { key: 'depth', header: 'Depth', cell: (log) => log.depth },
                                {
                                    key: 'reason',
                                    header: 'How it ended',
                                    cell: (log) => log.ended_reason_label ?? '—',
                                },
                                { key: 'ip', header: 'IP address', cell: (log) => log.ip_address ?? '—' },
                            ]}
                        />
                    </ListRegion>
                    {list.status === 'ready' && <Pagination links={logs.links} />}
                </div>
            </div>
        </CentralLayout>
    );
}
