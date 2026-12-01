import PageHeader from '@/Components/PageHeader';
import { TenantGuestLayout } from '@/Layouts/TenantChrome';
import { Head } from '@inertiajs/react';

export default function Suspended() {
    return (
        <TenantGuestLayout>
            <Head title="Suspended" />

            <PageHeader
                title="This account is suspended"
                description="Sign-in is unavailable until the account is reactivated."
            />
        </TenantGuestLayout>
    );
}