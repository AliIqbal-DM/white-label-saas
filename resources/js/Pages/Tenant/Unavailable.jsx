import PageHeader from '@/Components/PageHeader';
import { TenantGuestLayout } from '@/Layouts/TenantChrome';
import { Head } from '@inertiajs/react';

export default function Unavailable() {
    return (
        <TenantGuestLayout>
            <Head title="Setting up" />

            <PageHeader
                title="This workspace is being set up"
                description="Sign-in is unavailable until setup finishes."
            />
        </TenantGuestLayout>
    );
}
