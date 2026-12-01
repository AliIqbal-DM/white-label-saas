import { TenantGuestLayout } from '@/Layouts/TenantLayout';
import { Head } from '@inertiajs/react';

export default function Unavailable() {
    return (
        <TenantGuestLayout>
            <Head title="Setting up" />

            <h1 className="text-lg font-semibold text-brand">
                This workspace is being set up
            </h1>
            <p className="mt-2 text-sm text-gray-600">
                Sign-in is unavailable until setup finishes.
            </p>
        </TenantGuestLayout>
    );
}
