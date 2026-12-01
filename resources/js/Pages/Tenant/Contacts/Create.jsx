import ContactForm from '@/Pages/Tenant/Contacts/ContactForm';
import AreaLayout from '@/Layouts/AreaLayout';
import { Head } from '@inertiajs/react';

export default function Create({ tags }) {
    return (
        <AreaLayout>
            <Head title="New contact" />

            <div className="py-8">
                <div className="mx-auto max-w-3xl sm:px-6 lg:px-8">
                    <ContactForm tags={tags} />
                </div>
            </div>
        </AreaLayout>
    );
}
