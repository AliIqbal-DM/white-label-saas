import TenantLayout from '@/Layouts/TenantLayout';
import { Head, Link, usePage } from '@inertiajs/react';

const roleLabels = {
    admin: 'Admin',
    user: 'User',
};

export default function Dashboard({ contactCount = 0 }) {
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
                        <p className="mt-4 text-sm text-gray-800">
                            You can see {contactCount} {contactCount === 1 ? 'contact' : 'contacts'}.
                        </p>
                        <div className="mt-2 flex flex-col items-start gap-2">
                            <Link
                                href={route('tenant.contacts.index')}
                                className="text-sm font-medium text-brand hover:text-accent focus:outline-none focus:ring-2 focus:ring-brand"
                            >
                                View contacts
                            </Link>
                            {auth.abilities?.users && (
                                <Link
                                    href={route('tenant.users.index')}
                                    className="text-sm font-medium text-brand hover:text-accent focus:outline-none focus:ring-2 focus:ring-brand"
                                >
                                    Manage users
                                </Link>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </TenantLayout>
    );
}
