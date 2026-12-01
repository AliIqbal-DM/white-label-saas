import { TenantGuestLayout } from '@/Layouts/TenantChrome';
import { Head, Link } from '@inertiajs/react';

export default function Forbidden({ dashboardUrl }) {
    return (
        <TenantGuestLayout>
            <Head title="Not allowed" />
            <h1 className="text-lg font-semibold text-slate-900">You do not have access to that page</h1>
            <p className="mt-2 text-sm text-slate-600">That part of the workspace is for a different role.</p>
            <Link
                href={dashboardUrl}
                className="mt-4 inline-flex cursor-pointer text-sm font-medium text-brand transition-colors duration-200 hover:text-accent focus:outline-none focus:ring-2 focus:ring-brand"
            >
                Back to your dashboard
            </Link>
        </TenantGuestLayout>
    );
}
