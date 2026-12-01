import ConfirmDialog from '@/Components/ConfirmDialog';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PageHeader from '@/Components/PageHeader';
import PrimaryButton from '@/Components/PrimaryButton';
import StatusBadge from '@/Components/StatusBadge';
import AreaLayout from '@/Layouts/AreaLayout';
import { useAreaRoute } from '@/lib/areaRoute';
import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

export default function Show({ contact, canUpdate, canDelete, canAddNote }) {
    const areaRoute = useAreaRoute();
    const note = useForm({ body: '' });
    const edit = useForm({ body: '' });
    const remove = useForm({});
    const removeContact = useForm({});
    const [editing, setEditing] = useState(null);
    const [deleting, setDeleting] = useState(null);
    const [confirmingContact, setConfirmingContact] = useState(false);

    const addNote = (event) => {
        event.preventDefault();

        note.post(areaRoute('contacts.notes.store', contact.id), {
            preserveScroll: true,
            onSuccess: () => note.reset(),
        });
    };

    const startEdit = (item) => {
        setEditing(item.id);
        edit.setData('body', item.body);
        edit.clearErrors();
    };

    const saveNote = (event) => {
        event.preventDefault();

        edit.put(areaRoute('contacts.notes.update', [contact.id, editing]), {
            preserveScroll: true,
            onSuccess: () => setEditing(null),
        });
    };

    const destroyNote = () => {
        remove.delete(areaRoute('contacts.notes.destroy', [contact.id, deleting.id]), {
            preserveScroll: true,
            onFinish: () => setDeleting(null),
        });
    };

    const destroyContact = () => {
        removeContact.delete(areaRoute('contacts.destroy', contact.id));
    };

    return (
        <AreaLayout>
            <Head title={contact.name} />

            <div className="ui-page max-w-3xl">
                    <div className="space-y-4 bg-white p-6 shadow-sm sm:rounded-lg">
                        <div className="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <PageHeader
                                    title={contact.name}
                                    actions={contact.is_shared ? <StatusBadge status="shared" /> : null}
                                />
                            </div>

                            <div className="flex items-center gap-4 text-sm">
                                {canUpdate && (
                                    <Link
                                        href={areaRoute(
                                            'contacts.edit',
                                            contact.id,
                                        )}
                                        className="text-brand hover:text-accent"
                                    >
                                        Edit
                                    </Link>
                                )}
                                {canDelete && (
                                    <button
                                        type="button"
                                        onClick={() => setConfirmingContact(true)}
                                        className="text-red-600 hover:text-red-800"
                                    >
                                        Delete
                                    </button>
                                )}
                            </div>
                        </div>

                        <dl className="grid gap-4 text-sm sm:grid-cols-2">
                            <Detail label="Email" value={contact.email} />
                            <Detail label="Phone" value={contact.phone} />
                            <Detail label="Company" value={contact.company} />
                            <Detail label="Owner" value={contact.owner} />
                        </dl>

                        <div>
                            <h2 className="text-sm font-medium text-gray-500">
                                Tags
                            </h2>
                            <div className="mt-2 flex flex-wrap gap-1">
                                {contact.tags.length === 0 && (
                                    <span className="text-sm text-gray-500">
                                        No tags
                                    </span>
                                )}
                                {contact.tags.map((tag) => (
                                    <span
                                        key={tag.id}
                                        className="inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700"
                                    >
                                        {tag.name}
                                    </span>
                                ))}
                            </div>
                        </div>
                    </div>

                    <section className="space-y-4 bg-white p-6 shadow-sm sm:rounded-lg">
                        <h2 className="text-lg font-medium text-gray-900">
                            Notes
                        </h2>

                        {contact.notes.length === 0 && (
                            <p className="text-sm text-gray-500">No notes yet.</p>
                        )}

                        <ul className="space-y-4">
                            {contact.notes.map((item) => (
                                <li
                                    key={item.id}
                                    className="rounded-md border border-gray-200 p-4"
                                >
                                    <div className="flex items-start justify-between gap-4">
                                        <p className="text-sm text-gray-600">
                                            <span className="font-medium text-gray-900">
                                                {item.author}
                                            </span>
                                            <span> · {item.created_at}</span>
                                        </p>

                                        <div className="flex gap-3 text-sm">
                                            {item.canUpdate && editing !== item.id && (
                                                <button
                                                    type="button"
                                                    onClick={() => startEdit(item)}
                                                    className="text-brand hover:text-accent"
                                                >
                                                    Edit
                                                </button>
                                            )}
                                            {item.canDelete && (
                                                <button
                                                    type="button"
                                                    onClick={() => setDeleting(item)}
                                                    className="text-red-600 hover:text-red-800"
                                                >
                                                    Delete
                                                </button>
                                            )}
                                        </div>
                                    </div>

                                    {editing === item.id ? (
                                        <form onSubmit={saveNote} className="mt-3">
                                            <textarea
                                                value={edit.data.body}
                                                onChange={(event) =>
                                                    edit.setData(
                                                        'body',
                                                        event.target.value,
                                                    )
                                                }
                                                rows="4"
                                                aria-label="Note"
                                                className="block w-full rounded-md border-gray-300 shadow-sm focus:border-brand focus:ring-brand"
                                            />
                                            <InputError
                                                message={edit.errors.body}
                                                className="mt-2"
                                            />
                                            <div className="mt-3 flex gap-3">
                                                <PrimaryButton brand processing={edit.processing}>
                                                    Save note
                                                </PrimaryButton>
                                                <button
                                                    type="button"
                                                    onClick={() => setEditing(null)}
                                                    className="text-sm text-gray-600"
                                                >
                                                    Cancel
                                                </button>
                                            </div>
                                        </form>
                                    ) : (
                                        <p className="mt-2 whitespace-pre-wrap text-sm text-gray-800">
                                            {item.body}
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ul>

                        {canAddNote && (
                            <form onSubmit={addNote} className="space-y-3">
                                <div>
                                    <InputLabel htmlFor="body" value="Add a note" />
                                    <textarea
                                        id="body"
                                        value={note.data.body}
                                        onChange={(event) =>
                                            note.setData('body', event.target.value)
                                        }
                                        rows="4"
                                        className="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-brand focus:ring-brand"
                                    />
                                    <InputError
                                        message={note.errors.body}
                                        className="mt-2"
                                    />
                                </div>

                                <PrimaryButton brand processing={note.processing}>
                                    Add note
                                </PrimaryButton>
                            </form>
                        )}
                    </section>
            </div>

            <ConfirmDialog
                open={deleting !== null}
                title="Delete this note"
                message="The note is removed. The contact stays."
                confirmLabel="Delete"
                tone="danger"
                brand
                processing={remove.processing}
                onClose={() => setDeleting(null)}
                onConfirm={destroyNote}
            />

            <ConfirmDialog
                open={confirmingContact}
                title={`Delete ${contact.name}`}
                message="This removes the contact and its notes."
                confirmLabel="Delete"
                tone="danger"
                brand
                processing={removeContact.processing}
                onClose={() => setConfirmingContact(false)}
                onConfirm={destroyContact}
            />
        </AreaLayout>
    );
}

function Detail({ label, value }) {
    return (
        <div>
            <dt className="font-medium text-gray-500">{label}</dt>
            <dd className="mt-1 text-gray-900">{value || '—'}</dd>
        </div>
    );
}
