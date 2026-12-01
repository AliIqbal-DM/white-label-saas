import DangerButton from '@/Components/DangerButton';
import Modal from '@/Components/Modal';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import AreaLayout from '@/Layouts/AreaLayout';
import { useAreaRoute } from '@/lib/areaRoute';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

export default function Index({ contacts, filters, tags }) {
    const areaRoute = useAreaRoute();
    const { data, setData, get, processing } = useForm({
        q: filters.q ?? '',
        tag: filters.tag ?? '',
    });
    const [deleting, setDeleting] = useState(null);
    const remove = useForm({});

    const visit = (tag = data.tag) => {
        router.get(
            areaRoute('contacts.index'),
            { q: data.q, tag },
            { preserveState: true, replace: true },
        );
    };

    const submit = (event) => {
        event.preventDefault();

        get(areaRoute('contacts.index'), {
            preserveState: true,
            replace: true,
        });
    };

    const destroy = (event) => {
        event.preventDefault();

        remove.delete(areaRoute('contacts.destroy', deleting.id), {
            preserveScroll: true,
            onFinish: () => setDeleting(null),
        });
    };

    return (
        <AreaLayout>
            <Head title="Contacts" />

            <div className="py-8">
                <div className="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        <h1 className="text-xl font-semibold text-gray-900">
                            Contacts
                        </h1>

                        <div className="flex items-center gap-3">
                            <Link
                                href={areaRoute('imports.create')}
                                className="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-brand focus:ring-offset-2"
                            >
                                Import CSV
                            </Link>

                            <Link
                                href={areaRoute('contacts.create')}
                                className="inline-flex items-center rounded-md bg-brand px-4 py-2 text-xs font-semibold uppercase tracking-widest text-brand-contrast hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-brand focus:ring-offset-2"
                            >
                                New contact
                            </Link>
                        </div>
                    </div>

                    <form
                        onSubmit={submit}
                        className="flex flex-col gap-3 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:rounded-lg"
                    >
                        <TextInput
                            value={data.q}
                            onChange={(event) => setData('q', event.target.value)}
                            placeholder="Search name, email, phone or company"
                            aria-label="Search contacts"
                            brand
                            className="w-full"
                        />

                        <select
                            value={data.tag}
                            onChange={(event) => {
                                const tag = event.target.value;
                                setData('tag', tag);
                                visit(tag);
                            }}
                            aria-label="Tag"
                            className="rounded-md border-gray-300 shadow-sm focus:border-brand focus:ring-brand"
                        >
                            <option value="">All tags</option>
                            {tags.map((tag) => (
                                <option key={tag.id} value={String(tag.id)}>
                                    {tag.name}
                                </option>
                            ))}
                        </select>

                        <button
                            type="submit"
                            disabled={processing}
                            className="inline-flex items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-brand focus:ring-offset-2 disabled:opacity-25"
                        >
                            Search
                        </button>
                    </form>

                    <div className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        <div className="overflow-x-auto">
                            <table className="min-w-full divide-y divide-gray-200 text-sm">
                                <thead className="bg-gray-50 text-left text-xs uppercase tracking-wider text-gray-500">
                                    <tr>
                                        <th className="px-6 py-3 font-medium">Name</th>
                                        <th className="px-6 py-3 font-medium">Email</th>
                                        <th className="px-6 py-3 font-medium">Phone</th>
                                        <th className="px-6 py-3 font-medium">Company</th>
                                        <th className="px-6 py-3 font-medium">Tags</th>
                                        <th className="px-6 py-3 font-medium">Shared</th>
                                        <th className="px-6 py-3 font-medium">Owner</th>
                                        <th className="px-6 py-3 font-medium">Actions</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-200 bg-white">
                                    {contacts.data.length === 0 && (
                                        <tr>
                                            <td
                                                colSpan="8"
                                                className="px-6 py-8 text-center text-gray-500"
                                            >
                                                No contacts match.
                                            </td>
                                        </tr>
                                    )}

                                    {contacts.data.map((contact) => (
                                        <tr key={contact.id}>
                                            <td className="px-6 py-4 font-medium text-gray-900">
                                                <Link
                                                    href={areaRoute(
                                                        'contacts.show',
                                                        contact.id,
                                                    )}
                                                    className="text-brand hover:text-accent"
                                                >
                                                    {contact.name}
                                                </Link>
                                            </td>
                                            <td className="px-6 py-4 text-gray-700">
                                                {contact.email}
                                            </td>
                                            <td className="px-6 py-4 text-gray-700">
                                                {contact.phone}
                                            </td>
                                            <td className="px-6 py-4 text-gray-700">
                                                {contact.company}
                                            </td>
                                            <td className="px-6 py-4">
                                                <div className="flex flex-wrap gap-1">
                                                    {contact.tags.map((tag) => (
                                                        <span
                                                            key={tag.id}
                                                            className="inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700"
                                                        >
                                                            {tag.name}
                                                        </span>
                                                    ))}
                                                </div>
                                            </td>
                                            <td className="px-6 py-4">
                                                {contact.is_shared && (
                                                    <span className="inline-flex rounded-full bg-brand px-2 py-0.5 text-xs font-medium text-brand-contrast">
                                                        Shared
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-6 py-4 text-gray-700">
                                                {contact.owner ?? '—'}
                                            </td>
                                            <td className="space-x-3 px-6 py-4">
                                                {contact.canUpdate && (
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
                                                {contact.canDelete && (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setDeleting(contact)
                                                        }
                                                        className="text-red-600 hover:text-red-800"
                                                    >
                                                        Delete
                                                    </button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <Pagination links={contacts.links} />
                    </div>
                </div>
            </div>

            <Modal show={deleting !== null} onClose={() => setDeleting(null)}>
                <form onSubmit={destroy} className="p-6">
                    <h2 className="text-lg font-medium text-gray-900">
                        Delete {deleting?.name}
                    </h2>

                    <p className="mt-2 text-sm text-gray-600">
                        This removes the contact and its notes.
                    </p>

                    <div className="mt-6 flex justify-end gap-3">
                        <SecondaryButton onClick={() => setDeleting(null)}>
                            Cancel
                        </SecondaryButton>

                        <DangerButton disabled={remove.processing}>
                            Delete
                        </DangerButton>
                    </div>
                </form>
            </Modal>
        </AreaLayout>
    );
}

function Pagination({ links }) {
    if (!links || links.length <= 3) {
        return null;
    }

    return (
        <nav
            className="flex flex-wrap gap-1 border-t border-gray-200 px-6 py-3"
            aria-label="Pagination"
        >
            {links.map((link, index) =>
                link.url ? (
                    <Link
                        key={index}
                        href={link.url}
                        preserveScroll
                        preserveState
                        className={
                            'rounded px-3 py-1 text-sm ' +
                            (link.active
                                ? 'bg-brand text-brand-contrast'
                                : 'text-gray-700 hover:bg-gray-100')
                        }
                        dangerouslySetInnerHTML={{ __html: link.label }}
                    />
                ) : (
                    <span
                        key={index}
                        className="rounded px-3 py-1 text-sm text-gray-400"
                        dangerouslySetInnerHTML={{ __html: link.label }}
                    />
                ),
            )}
        </nav>
    );
}
