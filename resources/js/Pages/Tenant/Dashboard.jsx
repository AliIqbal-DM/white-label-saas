import TenantLayout from '@/Layouts/TenantLayout';
import { Head, usePage } from '@inertiajs/react';

export default function Dashboard() {
    const { auth } = usePage().props;

    return (
        <TenantLayout>
            <Head title="Dashboard" />

            <div className="py-12">
                <div className="mx-auto max-w-7xl sm:px-6 lg:px-8">
                    <div className="overflow-hidden bg-white p-6 shadow-sm sm:rounded-lg">
                        <p className="text-gray-900">{auth.user.name}</p>
                        <p className="mt-1 text-sm text-gray-600">{auth.user.role}</p>
                    </div>
                </div>
            </div>
        </TenantLayout>
    );
}
