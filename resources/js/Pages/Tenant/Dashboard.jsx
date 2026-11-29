import TenantLayout from '@/Layouts/TenantLayout';
import { Head, Link, usePage } from '@inertiajs/react';

const roleLabels = {
    admin: 'Admin',
    user: 'User',
};

export default function Dashboard() {
    const { auth } = usePage().props;
    const role = roleLabels[auth.user.role] ?? auth.user.role;

    return (
        <TenantLayout>
            <Head title="Dashboard" />

            <div className="py-12">
                <div className="mx-auto max-w-7xl sm:px-6 lg:px-8">
                    <div className="overflow-hidden bg-white p-6 shadow-sm sm:rounded-lg">
                        <h1 className="text-xl font-semibold text-gray-900">Hello, {auth.user.name}</h1>
                        <p className="mt-1 text-sm text-gray-600">You are signed in as {role}.</p>
                        {auth.abilities?.users && (
                            <Link
                                href={route('tenant.users.index')}
                                className="mt-4 inline-flex text-sm font-medium text-brand hover:text-accent focus:outline-none focus:ring-2 focus:ring-brand"
                            >
                                Manage users
                            </Link>
                        )}
                    </div>
                </div>
            </div>
        </TenantLayout>
    );
}
