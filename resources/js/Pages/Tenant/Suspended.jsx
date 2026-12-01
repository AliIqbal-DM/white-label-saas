import { TenantGuestLayout } from '@/Layouts/TenantChrome';
import { Head } from '@inertiajs/react';

export default function Suspended() {
    return (
        <TenantGuestLayout>
            <Head title="Suspended" />

            <h1 className="text-lg font-semibold text-brand">This account is suspended</h1>
            <p className="mt-2 text-sm text-gray-600">
                Sign-in is unavailable until the account is reactivated.
            </p>
        </TenantGuestLayout>
    );
}