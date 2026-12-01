import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import DangerButton from '@/Components/DangerButton';
import TextInput from '@/Components/TextInput';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

export default function Index({ users, filters }) {
    const { data, setData, get, processing } = useForm({
        search: filters.search ?? '',
        role: filters.role ?? 'all',
    });
    const [deleting, setDeleting] = useState(null);
    const [loggingInAs, setLoggingInAs] = useState(null);
    const remove = useForm({});
    const impersonate = useForm({});

    const submit = (event) => {
        event.preventDefault();

        get(route('tenant.admin.users.index'), {
            preserveState: true,
            replace: true,
        });
    };

    const filterRole = (role) => {
        setData('role', role);
        router.get(
            route('tenant.admin.users.index'),
            { search: data.search, role },
            { preserveState: true, replace: true },
        );
    };

    const destroy = (event) => {
        event.preventDefault();

        remove.delete(route('tenant.admin.users.destroy', deleting.id), {
            preserveScroll: true,
            onFinish: () => setDeleting(null),
        });
    };

    const confirmLoginAs = (event) => {
        event.preventDefault();

        impersonate.post(route('tenant.admin.users.impersonate', loggingInAs.id));
    };

    return (
        <AdminLayout>
            <Head title="Users" />

            <div className="py-8">
                <div className="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                    <div className="flex items-center justify-between gap-4">
                        <h1 className="text-xl font-semibold text-gray-900">
                            Users
                        </h1>

                        <Link
                            href={route('tenant.admin.users.create')}
                            className="inline-flex items-center rounded-md bg-brand px-4 py-2 text-xs font-semibold uppercase tracking-widest text-brand-contrast hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-brand focus:ring-offset-2"
                        >
                            New user
                        </Link>
                    </div>

                    <form
                        onSubmit={submit}
                        className="flex flex-col gap-3 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:rounded-lg"
                    >
                        <TextInput
                            value={data.search}
                            onChange={(event) =>
                                setData('search', event.target.value)
                            }
                            placeholder="Search name or email"
                            aria-label="Search users"
                            brand
                            className="w-full"
                        />

                        <select
                            value={data.role}
                            onChange={(event) => filterRole(event.target.value)}
                            aria-label="Role"
                            className="rounded-md border-gray-300 shadow-sm focus:border-brand focus:ring-brand"
                        >
                            <option value="all">All roles</option>
                            <option value="admin">Admin</option>
                            <option value="user">User</option>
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
                                        <th className="px-6 py-3 font-medium">
                                            Name
                                        </th>
                                        <th className="px-6 py-3 font-medium">
                                            Email
                                        </th>
                                        <th className="px-6 py-3 font-medium">
                                            Role
                                        </th>
                                        <th className="px-6 py-3 font-medium">
                                            Created
                                        </th>
                                        <th className="px-6 py-3 font-medium">
                                            Actions
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-200 bg-white">
                                    {users.data.length === 0 && (
                                        <tr>
                                            <td
                                                colSpan="5"
                                                className="px-6 py-8 text-center text-gray-500"
                                            >
                                                No users match.
                                            </td>
                                        </tr>
                                    )}

                                    {users.data.map((user) => (
                                        <tr key={user.id}>
                                            <td className="px-6 py-4 font-medium text-gray-900">
                                                {user.name}
                                            </td>
                                            <td className="px-6 py-4 text-gray-700">
                                                {user.email}
                                            </td>
                                            <td className="px-6 py-4">
                                                <span className="inline-flex flex-wrap items-center gap-2">
                                                    <RoleBadge role={user.role} />
                                                    {user.is_owner && <OwnerBadge />}
                                                </span>
                                            </td>
                                            <td className="px-6 py-4 text-gray-700">
                                                {user.created_at}
                                            </td>
                                            <td className="space-x-3 px-6 py-4">
                                                <Link
                                                    href={route(
                                                        'tenant.admin.users.edit',
                                                        user.id,
                                                    )}
                                                    className="text-brand hover:text-accent"
                                                >
                                                    Edit
                                                </Link>
                                                {user.canImpersonate && (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setLoggingInAs(user)
                                                        }
                                                        className="text-brand hover:text-accent"
                                                    >
                                                        Log in as
                                                    </button>
                                                )}
                                                {user.canDelete && (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setDeleting(user)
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

                        <Pagination links={users.links} />
                    </div>
                </div>
            </div>

            <Modal
                show={loggingInAs !== null}
                onClose={() => setLoggingInAs(null)}
            >
                <form onSubmit={confirmLoginAs} className="p-6">
                    <h2 className="text-lg font-medium text-gray-900">
                        Log in as {loggingInAs?.name}
                    </h2>

                    <p className="mt-2 text-sm text-gray-600">
                        You will be signed in as {loggingInAs?.name}. Stop
                        returns you to this page.
                    </p>

                    <div className="mt-6 flex justify-end gap-3">
                        <SecondaryButton onClick={() => setLoggingInAs(null)}>
                            Cancel
                        </SecondaryButton>

                        <PrimaryButton
                            brand
                            disabled={impersonate.processing}
                        >
                            Log in as
                        </PrimaryButton>
                    </div>
                </form>
            </Modal>

            <Modal
                show={deleting !== null}
                onClose={() => setDeleting(null)}
            >
                <form onSubmit={destroy} className="p-6">
                    <h2 className="text-lg font-medium text-gray-900">
                        Delete {deleting?.name}
                    </h2>

                    <p className="mt-2 text-sm text-gray-600">
                        This removes their account and signs them out.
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
        </AdminLayout>
    );
}

function OwnerBadge() {
    return (
        <span className="inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900">
            Owner
        </span>
    );
}

function RoleBadge({ role }) {
    const admin = role === 'admin';

    return (
        <span
            className={
                'inline-flex rounded-full px-2 py-0.5 text-xs font-medium ' +
                (admin
                    ? 'bg-brand text-brand-contrast'
                    : 'bg-gray-100 text-gray-700')
            }
        >
            {admin ? 'Admin' : 'User'}
        </span>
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
