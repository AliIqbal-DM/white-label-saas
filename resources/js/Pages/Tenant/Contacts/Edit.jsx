import ContactForm from '@/Pages/Tenant/Contacts/ContactForm';
import TenantLayout from '@/Layouts/TenantLayout';
import { Head } from '@inertiajs/react';

export default function Edit({ contact, tags, canDelete }) {
    return (
        <TenantLayout>
            <Head title={`Edit ${contact.name}`} />

            <div className="py-8">
                <div className="mx-auto max-w-3xl sm:px-6 lg:px-8">
                    <ContactForm
                        contact={contact}
                        tags={tags}
                        canDelete={canDelete}
                    />
                </div>
            </div>
        </TenantLayout>
    );
}
