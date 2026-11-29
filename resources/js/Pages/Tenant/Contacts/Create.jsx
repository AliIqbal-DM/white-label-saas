import ContactForm from '@/Pages/Tenant/Contacts/ContactForm';
import TenantLayout from '@/Layouts/TenantLayout';
import { Head } from '@inertiajs/react';

export default function Create({ tags }) {
    return (
        <TenantLayout>
            <Head title="New contact" />

            <div className="py-8">
                <div className="mx-auto max-w-3xl sm:px-6 lg:px-8">
                    <ContactForm tags={tags} />
                </div>
            </div>
        </TenantLayout>
    );
}
