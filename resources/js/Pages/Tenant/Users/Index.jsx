import ConfirmDialog from '@/Components/ConfirmDialog';
import InputLabel from '@/Components/InputLabel';
import ListRegion from '@/Components/ListRegion';
import PageHeader from '@/Components/PageHeader';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge from '@/Components/StatusBadge';
import TextInput from '@/Components/TextInput';
import AdminLayout from '@/Layouts/AdminLayout';
import { useListState } from '@/lib/useListState';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

const selectClass =
    'min-h-11 rounded-md border-border bg-surface text-sm text-text shadow-sm focus:border-brand focus:outline-none focus-visible:ring-2 focus-visible:ring-brand';

export default function Index({ users, filters }) {
    const { data, setData, get, processing } = useForm({
        search: filters.search ?? '',
        role: filters.role ?? 'all',
    });
    const [deleting, setDeleting] = useState(null);
    const [loggingInAs, setLoggingInAs] = useState(null);
    const remove = useForm({});
    const impersonate = useForm({});
    const filtered = (filters.search ?? '') !== '' || (filters.role ?? 'all') !== 'all';
    const list = useListState(users.data.length);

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

    const clear = () => {
        setData({ search: '', role: 'all' });
        router.get(
            route('tenant.admin.users.index'),
            { search: '', role: 'all' },
            { preserveState: true, replace: true },
        );
    };

    return (
        <AdminLayout>
            <Head title="Users" />

            <div className="ui-page">
                <PageHeader
                    title="Users"
                    description="People who can sign in to this workspace."
                    actions={
                        <Link
                            href={route('tenant.admin.users.create')}
                            className="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-md bg-brand px-4 text-sm font-semibold text-brand-contrast transition-opacity duration-200 hover:opacity-90 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                        >
                            New user
                        </Link>
                    }
                />

                <form onSubmit={submit} className="ui-card flex flex-col gap-3 p-4 sm:flex-row sm:items-end">
                    <div className="min-w-0 flex-1">
                        <InputLabel htmlFor="user-search" value="Search" />
                        <TextInput
                            id="user-search"
                            value={data.search}
                            onChange={(event) => setData('search', event.target.value)}
                            placeholder="Name or email"
                            brand
                            className="mt-1 w-full"
                        />
                    </div>
                    <div>
                        <InputLabel htmlFor="user-role" value="Role" />
                        <select
                            id="user-role"
                            value={data.role}
                            onChange={(event) => filterRole(event.target.value)}
                            className={`mt-1 ${selectClass}`}
                        >
                            <option value="all">All roles</option>
                            <option value="admin">Admin</option>
                            <option value="user">User</option>
                        </select>
                    </div>
                    <SecondaryButton type="submit" processing={processing}>
                        Search
                    </SecondaryButton>
                </form>

                <div className="ui-card">
                    <ListRegion
                        status={list.status}
                        onRetry={list.retry}
                        brand
                        emptyTitle={filtered ? 'No users match these filters' : 'No users yet'}
                        emptyMessage={filtered ? 'Try a different name, email or role.' : 'Add someone who can sign in.'}
                        emptyAction={
                            filtered
                                ? { label: 'Clear filters', onClick: clear }
                                : { label: 'New user', href: route('tenant.admin.users.create'), brand: true }
                        }
                    >
                        <ResponsiveTable
                            caption="Users"
                            rows={users.data}
                            rowKey={(user) => user.id}
                            columns={[
                                { key: 'name', header: 'Name', cell: (user) => <span className="font-medium">{user.name}</span> },
                                { key: 'email', header: 'Email', cell: (user) => user.email },
                                {
                                    key: 'role',
                                    header: 'Role',
                                    cell: (user) => (
                                        <span className="inline-flex flex-wrap items-center gap-2">
                                            <StatusBadge status={user.role === 'admin' ? 'admin' : 'user'} />
                                            {user.is_owner && <StatusBadge status="owner" />}
                                        </span>
                                    ),
                                },
                                { key: 'created', header: 'Created', cell: (user) => user.created_at },
                                {
                                    key: 'actions',
                                    header: 'Actions',
                                    cell: (user) => (
                                        <div className="flex flex-wrap gap-x-4">
                                            <Link
                                                href={route('tenant.admin.users.edit', user.id)}
                                                className="inline-flex min-h-11 items-center font-medium text-brand hover:text-accent focus:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                                            >
                                                Edit
                                            </Link>
                                            {user.canImpersonate && (
                                                <button
                                                    type="button"
                                                    onClick={() => setLoggingInAs(user)}
                                                    className="inline-flex min-h-11 cursor-pointer items-center font-medium text-brand hover:text-accent focus:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                                                >
                                                    Log in as
                                                </button>
                                            )}
                                            {user.canDelete && (
                                                <button
                                                    type="button"
                                                    onClick={() => setDeleting(user)}
                                                    className="inline-flex min-h-11 cursor-pointer items-center font-medium text-danger hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-danger"
                                                >
                                                    Delete
                                                </button>
                                            )}
                                        </div>
                                    ),
                                },
                            ]}
                        />
                    </ListRegion>
                    {list.status === 'ready' && <Pagination links={users.links} brand />}
                </div>
            </div>

            <ConfirmDialog
                open={loggingInAs !== null}
                title={`Log in as ${loggingInAs?.name ?? 'this user'}`}
                message={`You will be signed in as ${loggingInAs?.name}. Stop returns you to this page.`}
                confirmLabel="Log in as"
                brand
                processing={impersonate.processing}
                onClose={() => setLoggingInAs(null)}
                onConfirm={() => {
                    impersonate.post(route('tenant.admin.users.impersonate', loggingInAs.id));
                }}
            />

            <ConfirmDialog
                open={deleting !== null}
                title={`Delete ${deleting?.name ?? 'this user'}`}
                message="This removes their account and signs them out."
                confirmLabel="Delete"
                tone="danger"
                brand
                processing={remove.processing}
                onClose={() => setDeleting(null)}
                onConfirm={() => {
                    remove.delete(route('tenant.admin.users.destroy', deleting.id), {
                        preserveScroll: true,
                        onFinish: () => setDeleting(null),
                    });
                }}
            />
        </AdminLayout>
    );
}
