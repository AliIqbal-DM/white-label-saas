import DangerButton from '@/Components/DangerButton';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

function OwnerBadge() {
    return (
        <span className="inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900">
            Owner
        </span>
    );
}

export default function Edit({
    user,
    roles,
    ownAccount,
    canDelete,
    canSetPassword,
    canImpersonate,
}) {
    const impersonating = Boolean(usePage().props.impersonation);
    const profile = useForm({
        name: user.name,
        email: user.email,
        role: user.role,
    });
    const password = useForm({
        password: '',
        password_confirmation: '',
    });
    const remove = useForm({});
    const impersonate = useForm({});
    const [confirmingDelete, setConfirmingDelete] = useState(false);
    const [confirmingLogin, setConfirmingLogin] = useState(false);

    const saveProfile = (event) => {
        event.preventDefault();

        profile.put(route('tenant.admin.users.update', user.id), {
            preserveState: 'errors',
        });
    };

    const savePassword = (event) => {
        event.preventDefault();

        password.put(route('tenant.admin.users.password', user.id), {
            preserveScroll: true,
            onSuccess: () => password.reset(),
        });
    };

    const destroy = (event) => {
        event.preventDefault();

        remove.delete(route('tenant.admin.users.destroy', user.id));
    };

    const confirmLoginAs = (event) => {
        event.preventDefault();

        impersonate.post(route('tenant.admin.users.impersonate', user.id));
    };

    return (
        <AdminLayout>
            <Head title={`Edit ${user.name}`} />

            <div className="py-8">
                <div className="mx-auto max-w-3xl space-y-6 sm:px-6 lg:px-8">
                    <form
                        onSubmit={saveProfile}
                        className="space-y-6 bg-white p-6 shadow-sm sm:rounded-lg"
                    >
                        <div className="flex items-center justify-between gap-4">
                            <h1 className="text-xl font-semibold text-gray-900">
                                Edit {user.name}
                            </h1>

                            {canImpersonate && (
                                <button
                                    type="button"
                                    onClick={() => setConfirmingLogin(true)}
                                    className="text-sm font-medium text-brand hover:text-accent"
                                >
                                    Log in as
                                </button>
                            )}
                        </div>

                        <div>
                            <InputLabel htmlFor="name" value="Name" />
                            <TextInput
                                id="name"
                                value={profile.data.name}
                                onChange={(event) =>
                                    profile.setData('name', event.target.value)
                                }
                                className="mt-1 block w-full"
                                brand
                                isFocused
                                required
                            />
                            <InputError
                                message={profile.errors.name}
                                className="mt-2"
                            />
                        </div>

                        {impersonating ? (
                            <p className="rounded-md bg-amber-50 p-4 text-sm text-amber-950">
                                Email changes are disabled during impersonation.
                            </p>
                        ) : (
                            <div>
                                <InputLabel htmlFor="email" value="Email" />
                                <TextInput
                                    id="email"
                                    type="email"
                                    value={profile.data.email}
                                    onChange={(event) =>
                                        profile.setData('email', event.target.value)
                                    }
                                    className="mt-1 block w-full"
                                    brand
                                    required
                                />
                                <InputError
                                    message={profile.errors.email}
                                    className="mt-2"
                                />
                            </div>
                        )}

                        {user.is_owner ? (
                            <div>
                                <InputLabel value="Role" />
                                <div className="mt-2 flex flex-wrap items-center gap-2">
                                    <span className="text-sm text-gray-900">
                                        Admin
                                    </span>
                                    <OwnerBadge />
                                </div>
                                <InputError
                                    message={profile.errors.role}
                                    className="mt-2"
                                />
                            </div>
                        ) : (
                            <div>
                                <InputLabel htmlFor="role" value="Role" />
                                <select
                                    id="role"
                                    value={profile.data.role}
                                    onChange={(event) =>
                                        profile.setData('role', event.target.value)
                                    }
                                    className="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-brand focus:ring-brand"
                                    required
                                >
                                    {roles.map((role) => (
                                        <option key={role.value} value={role.value}>
                                            {role.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    message={profile.errors.role}
                                    className="mt-2"
                                />
                            </div>
                        )}

                        <div className="flex items-center gap-4">
                            <PrimaryButton brand disabled={profile.processing}>
                                Save
                            </PrimaryButton>

                            <Link
                                href={route('tenant.admin.users.index')}
                                className="text-sm text-gray-600 hover:text-gray-900"
                            >
                                Back to users
                            </Link>
                        </div>
                    </form>

                    {impersonating ? (
                        <section className="bg-white p-6 shadow-sm sm:rounded-lg">
                            <h2 className="text-lg font-medium text-gray-900">
                                Set new password
                            </h2>
                            <p className="mt-2 rounded-md bg-amber-50 p-4 text-sm text-amber-950">
                                Password changes are disabled during impersonation.
                            </p>
                        </section>
                    ) : canSetPassword ? (
                        <form
                            onSubmit={savePassword}
                            className="space-y-6 bg-white p-6 shadow-sm sm:rounded-lg"
                        >
                            <h2 className="text-lg font-medium text-gray-900">
                                Set new password
                            </h2>
                            <p className="text-sm text-gray-600">
                                This signs them out everywhere.
                            </p>

                            <div>
                                <InputLabel
                                    htmlFor="password"
                                    value="New password"
                                />
                                <TextInput
                                    id="password"
                                    type="password"
                                    value={password.data.password}
                                    onChange={(event) =>
                                        password.setData(
                                            'password',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1 block w-full"
                                    brand
                                    autoComplete="new-password"
                                />
                                <InputError
                                    message={password.errors.password}
                                    className="mt-2"
                                />
                            </div>

                            <div>
                                <InputLabel
                                    htmlFor="password_confirmation"
                                    value="Confirm password"
                                />
                                <TextInput
                                    id="password_confirmation"
                                    type="password"
                                    value={password.data.password_confirmation}
                                    onChange={(event) =>
                                        password.setData(
                                            'password_confirmation',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1 block w-full"
                                    brand
                                    autoComplete="new-password"
                                />
                            </div>

                            <PrimaryButton
                                brand
                                disabled={password.processing}
                            >
                                Set password
                            </PrimaryButton>
                        </form>
                    ) : (
                        ownAccount && (
                            <section className="bg-white p-6 shadow-sm sm:rounded-lg">
                                <h2 className="text-lg font-medium text-gray-900">
                                    Password
                                </h2>
                                <p className="mt-2 text-sm text-gray-600">
                                    Change your password on{' '}
                                    <Link
                                        href={route('tenant.admin.account.edit')}
                                        className="font-medium text-brand hover:text-accent"
                                    >
                                        My account
                                    </Link>
                                    . Your current password is required there.
                                </p>
                            </section>
                        )
                    )}

                    {canDelete && (
                        <section className="bg-white p-6 shadow-sm sm:rounded-lg">
                            <h2 className="text-lg font-medium text-gray-900">
                                Delete user
                            </h2>
                            <p className="mt-2 text-sm text-gray-600">
                                This removes their account and signs them out.
                            </p>
                            <DangerButton
                                type="button"
                                className="mt-4"
                                onClick={() => setConfirmingDelete(true)}
                            >
                                Delete
                            </DangerButton>
                        </section>
                    )}
                </div>
            </div>

            <Modal
                show={confirmingLogin}
                onClose={() => setConfirmingLogin(false)}
            >
                <form onSubmit={confirmLoginAs} className="p-6">
                    <h2 className="text-lg font-medium text-gray-900">
                        Log in as {user.name}
                    </h2>

                    <p className="mt-2 text-sm text-gray-600">
                        You will be signed in as {user.name}. Stop returns
                        you to the users page.
                    </p>

                    <div className="mt-6 flex justify-end gap-3">
                        <SecondaryButton
                            onClick={() => setConfirmingLogin(false)}
                        >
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
                show={confirmingDelete}
                onClose={() => setConfirmingDelete(false)}
            >
                <form onSubmit={destroy} className="p-6">
                    <h2 className="text-lg font-medium text-gray-900">
                        Delete {user.name}
                    </h2>
                    <p className="mt-2 text-sm text-gray-600">
                        This removes their account and signs them out.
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
        </AdminLayout>
    );
}
