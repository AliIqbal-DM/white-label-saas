import TenantLayout from '@/Layouts/TenantLayout';
import { Head, Link } from '@inertiajs/react';

export default function Import() {
    return (
        <TenantLayout>
            <Head title="Import contacts" />

            <div className="py-8">
                <div className="mx-auto max-w-3xl sm:px-6 lg:px-8">
                    <div className="space-y-4 bg-white p-6 shadow-sm sm:rounded-lg">
                        <h1 className="text-xl font-semibold text-gray-900">
                            Import CSV
                        </h1>

                        <p className="text-sm text-gray-600">
                            CSV import is not available yet.
                        </p>

                        <Link
                            href={route('tenant.contacts.index')}
                            className="inline-flex text-sm font-medium text-brand hover:text-accent"
                        >
                            Back to contacts
                        </Link>
                    </div>
                </div>
            </div>
        </TenantLayout>
    );
}
