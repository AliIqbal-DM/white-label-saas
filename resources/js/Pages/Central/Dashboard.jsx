import PageHeader from '@/Components/PageHeader';
import CentralLayout from '@/Layouts/CentralLayout';
import { Head, usePage } from '@inertiajs/react';
import StatusBadge from '@/Components/StatusBadge';

export default function Dashboard() {
    const { auth } = usePage().props;

    return (
        <CentralLayout>
            <Head title="Central" />

            <div className="ui-page">
                <PageHeader title="Central" description="Platform overview." />
                <div className="ui-card p-6">
                    <p className="text-text">{auth.user.name}</p>
                    <div className="mt-2">
                        <StatusBadge tone="user" label={auth.user.role} />
                    </div>
                </div>
            </div>
        </CentralLayout>
    );
}
