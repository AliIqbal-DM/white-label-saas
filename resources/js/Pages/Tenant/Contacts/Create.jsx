import ContactForm from '@/Pages/Tenant/Contacts/ContactForm';
import AreaLayout from '@/Layouts/AreaLayout';
import { Head } from '@inertiajs/react';

export default function Create({ tags }) {
    return (
        <AreaLayout>
            <Head title="New contact" />

            <div className="ui-page max-w-3xl">
                <ContactForm tags={tags} />
            </div>
        </AreaLayout>
    );
}
