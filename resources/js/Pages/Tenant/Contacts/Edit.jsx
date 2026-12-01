import ContactForm from '@/Pages/Tenant/Contacts/ContactForm';
import AreaLayout from '@/Layouts/AreaLayout';
import { Head } from '@inertiajs/react';

export default function Edit({ contact, tags, canDelete }) {
    return (
        <AreaLayout>
            <Head title={`Edit ${contact.name}`} />

            <div className="ui-page max-w-3xl">
                <ContactForm
                    contact={contact}
                    tags={tags}
                    canDelete={canDelete}
                />
            </div>
        </AreaLayout>
    );
}
