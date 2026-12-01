import AuditTabs from '@/Components/AuditTabs';
import ListRegion from '@/Components/ListRegion';
import PageHeader from '@/Components/PageHeader';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import StatusBadge from '@/Components/StatusBadge';
import CentralLayout from '@/Layouts/CentralLayout';
import { useListState } from '@/lib/useListState';
import { Head } from '@inertiajs/react';

export default function Credentials({ events }) {
    const list = useListState(events.data.length);

    return (
        <CentralLayout>
            <Head title="Credential access" />

            <div className="ui-page">
                <PageHeader title="Audit log" description="When a central admin revealed or reset a first-admin password." />
                <AuditTabs current="credentials" />

                <div className="ui-card">
                    <ListRegion
                        status={list.status}
                        onRetry={list.retry}
                        emptyTitle="No credential access yet"
                        emptyMessage="Reveals and password resets are recorded here."
                    >
                        <ResponsiveTable
                            caption="Credential access"
                            rows={events.data}
                            rowKey={(event) => event.id}
                            columns={[
                                { key: 'when', header: 'When', cell: (event) => event.created_at },
                                {
                                    key: 'action',
                                    header: 'Action',
                                    cell: (event) => <StatusBadge tone="user" label={event.action_label} />,
                                },
                                {
                                    key: 'who',
                                    header: 'Who',
                                    cell: (event) => (
                                        <>
                                            <div className="font-medium">{event.actor_name}</div>
                                            <div className="break-all text-muted">{event.actor_email}</div>
                                        </>
                                    ),
                                },
                                {
                                    key: 'tenant',
                                    header: 'Tenant',
                                    cell: (event) => (
                                        <>
                                            <div>{event.tenant_name}</div>
                                            <div className="text-xs text-muted">{event.tenant_id}</div>
                                        </>
                                    ),
                                },
                                { key: 'subject', header: 'Subject', cell: (event) => event.subject ?? '—' },
                                { key: 'ip', header: 'IP address', cell: (event) => event.ip_address ?? '—' },
                            ]}
                        />
                    </ListRegion>
                    {list.status === 'ready' && <Pagination links={events.links} />}
                </div>
            </div>
        </CentralLayout>
    );
}
