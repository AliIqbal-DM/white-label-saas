import Checkbox from '@/Components/Checkbox';
import DangerButton from '@/Components/DangerButton';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { useAreaRoute } from '@/lib/areaRoute';
import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import TagInput from '@/Pages/Tenant/Contacts/TagInput';

export default function ContactForm({ contact = null, tags, canDelete = false }) {
    const areaRoute = useAreaRoute();
    const editing = contact !== null;
    const form = useForm({
        name: contact?.name ?? '',
        email: contact?.email ?? '',
        phone: contact?.phone ?? '',
        company: contact?.company ?? '',
        is_shared: contact?.is_shared ?? false,
        tags: contact?.tags ?? [],
    });
    const remove = useForm({});
    const [confirmingDelete, setConfirmingDelete] = useState(false);

    const submit = (event) => {
        event.preventDefault();

        if (editing) {
            form.put(areaRoute('contacts.update', contact.id));

            return;
        }

        form.post(areaRoute('contacts.store'));
    };

    const destroy = (event) => {
        event.preventDefault();

        remove.delete(areaRoute('contacts.destroy', contact.id));
    };

    return (
        <form
            onSubmit={submit}
            className="space-y-6 bg-white p-6 shadow-sm sm:rounded-lg"
        >
            <h1 className="text-xl font-semibold text-gray-900">
                {editing ? `Edit ${contact.name}` : 'New contact'}
            </h1>

            <div>
                <InputLabel htmlFor="name" value="Name" />
                <TextInput
                    id="name"
                    value={form.data.name}
                    onChange={(event) => form.setData('name', event.target.value)}
                    className="mt-1 block w-full"
                    brand
                    isFocused
                    required
                />
                <InputError message={form.errors.name} className="mt-2" />
            </div>

            <div>
                <InputLabel htmlFor="email" value="Email" />
                <TextInput
                    id="email"
                    type="email"
                    value={form.data.email ?? ''}
                    onChange={(event) => form.setData('email', event.target.value)}
                    className="mt-1 block w-full"
                    brand
                />
                <InputError message={form.errors.email} className="mt-2" />
            </div>

            <div>
                <InputLabel htmlFor="phone" value="Phone" />
                <TextInput
                    id="phone"
                    value={form.data.phone ?? ''}
                    onChange={(event) => form.setData('phone', event.target.value)}
                    className="mt-1 block w-full"
                    brand
                />
                <InputError message={form.errors.phone} className="mt-2" />
            </div>

            <div>
                <InputLabel htmlFor="company" value="Company" />
                <TextInput
                    id="company"
                    value={form.data.company ?? ''}
                    onChange={(event) =>
                        form.setData('company', event.target.value)
                    }
                    className="mt-1 block w-full"
                    brand
                />
                <InputError message={form.errors.company} className="mt-2" />
            </div>

            <label className="flex items-center gap-2 text-sm text-gray-700">
                <Checkbox
                    brand
                    checked={form.data.is_shared}
                    onChange={(event) =>
                        form.setData('is_shared', event.target.checked)
                    }
                />
                Share with everyone in this workspace
            </label>
            <InputError message={form.errors.is_shared} />

            <TagInput
                options={tags}
                value={form.data.tags}
                onChange={(next) => form.setData('tags', next)}
                error={form.errors.tags}
            />

            <div className="flex items-center justify-between gap-4">
                <div className="flex items-center gap-4">
                    <PrimaryButton brand disabled={form.processing}>
                        {editing ? 'Save contact' : 'Create contact'}
                    </PrimaryButton>

                    <Link
                        href={
                            editing
                                ? areaRoute('contacts.show', contact.id)
                                : areaRoute('contacts.index')
                        }
                        className="text-sm text-gray-600 hover:text-gray-900"
                    >
                        Cancel
                    </Link>
                </div>

                {editing && canDelete && (
                    <button
                        type="button"
                        onClick={() => setConfirmingDelete(true)}
                        className="text-sm text-red-600 hover:text-red-800"
                    >
                        Delete
                    </button>
                )}
            </div>

            <Modal
                show={confirmingDelete}
                onClose={() => setConfirmingDelete(false)}
            >
                <form onSubmit={destroy} className="p-6">
                    <h2 className="text-lg font-medium text-gray-900">
                        Delete {contact?.name}
                    </h2>

                    <p className="mt-2 text-sm text-gray-600">
                        This removes the contact and its notes.
                    </p>

                    <div className="mt-6 flex justify-end gap-3">
                        <SecondaryButton
                            onClick={() => setConfirmingDelete(false)}
                        >
                            Cancel
                        </SecondaryButton>

                        <DangerButton disabled={remove.processing}>
                            Delete
                        </DangerButton>
                    </div>
                </form>
            </Modal>
        </form>
    );
}
