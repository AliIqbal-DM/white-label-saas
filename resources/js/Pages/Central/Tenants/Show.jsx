import Checkbox from '@/Components/Checkbox';
import DangerButton from '@/Components/DangerButton';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import CentralLayout from '@/Layouts/CentralLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';

export default function Show({ tenant, abilities, brandingUrl }) {
    const { errors } = usePage().props;
    const [confirmingDelete, setConfirmingDelete] = useState(
        Boolean(errors.name),
    );
    const deleteForm = useForm({
        name: '',
    });
    const domainForm = useForm({
        domain: '',
        is_primary: false,
    });

    const deleteTenant = (event) => {
        event.preventDefault();

        deleteForm.delete(route('central.tenants.destroy', tenant.id));
    };

    const nameError = deleteForm.errors.name || errors.name;
    const domainError = domainForm.errors.domain || errors.domain;

    const addDomain = (event) => {
        event.preventDefault();

        domainForm.post(route('central.tenants.domains.store', tenant.id), {
            preserveScroll: true,
            onSuccess: () => domainForm.reset(),
        });
    };

    return (
        <CentralLayout
            header={
                <div className="flex items-center justify-between gap-4">
                    <h2 className="text-xl font-semibold leading-tight text-gray-800">
                        {tenant.name}
                    </h2>

                    <div className="flex items-center gap-3">
                        {abilities.update && (
                            <Link
                                href={route('central.tenants.edit', tenant.id)}
                                className="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 shadow-sm hover:bg-gray-50"
                            >
                                Edit
                            </Link>
                        )}

                        {abilities.suspend && tenant.status === 'active' && (
                            <button
                                type="button"
                                onClick={() =>
                                    confirmPost(
                                        `Suspend ${tenant.name}?`,
                                        route(
                                            'central.tenants.suspend',
                                            tenant.id,
                                        ),
                                    )
                                }
                                className="inline-flex items-center rounded-md border border-transparent bg-amber-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-amber-500"
                            >
                                Suspend
                            </button>
                        )}

                        {abilities.reactivate &&
                            tenant.status === 'suspended' && (
                                <button
                                    type="button"
                                    onClick={() =>
                                        confirmPost(
                                            `Reactivate ${tenant.name}?`,
                                            route(
                                                'central.tenants.reactivate',
                                                tenant.id,
                                            ),
                                        )
                                    }
                                    className="inline-flex items-center rounded-md border border-transparent bg-gray-800 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-gray-700"
                                >
                                    Reactivate
                                </button>
                            )}

                        {abilities.delete && (
                            <button
                                type="button"
                                onClick={() => setConfirmingDelete(true)}
                                className="inline-flex items-center rounded-md border border-transparent bg-red-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-red-500"
                            >
                                Delete
                            </button>
                        )}
                    </div>
                </div>
            }
        >
            <Head title={tenant.name} />

            <div className="py-12">
                <div className="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                    <nav className="flex gap-6 border-b border-gray-200">
                        <span className="border-b-2 border-indigo-500 px-1 pb-3 text-sm font-medium text-gray-900">
                            Overview
                        </span>
                        {brandingUrl && (
                            <Link
                                href={brandingUrl}
                                className="px-1 pb-3 text-sm font-medium text-gray-500 hover:text-gray-800"
                            >
                                Branding
                            </Link>
                        )}
                    </nav>

                    <section className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        <dl className="divide-y divide-gray-200">
                            <Detail label="Name" value={tenant.name} />
                            <Detail label="Id" value={tenant.id} />
                            <div className="grid gap-1 px-6 py-4 sm:grid-cols-3">
                                <dt className="text-sm font-medium text-gray-500">
                                    Status
                                </dt>
                                <dd className="sm:col-span-2">
                                    <StatusBadge status={tenant.status} />
                                </dd>
                            </div>
                            <Detail label="Created" value={tenant.created_at} />
                        </dl>
                    </section>

                    <section className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        <div className="border-b border-gray-200 px-6 py-4">
                            <h3 className="text-base font-semibold text-gray-900">
                                Domains
                            </h3>
                        </div>

                        {domainError && (
                            <div
                                role="alert"
                                className="mx-6 mt-4 rounded-md bg-red-50 p-4 text-sm text-red-800"
                            >
                                {domainError}
                            </div>
                        )}

                        {abilities.manageDomains && (
                            <form
                                onSubmit={addDomain}
                                className="space-y-4 border-b border-gray-200 px-6 py-4"
                            >
                                <div>
                                    <InputLabel
                                        htmlFor="domain"
                                        value="Add a domain"
                                    />

                                    <TextInput
                                        id="domain"
                                        value={domainForm.data.domain}
                                        onChange={(event) =>
                                            domainForm.setData(
                                                'domain',
                                                event.target.value,
                                            )
                                        }
                                        className="mt-1 block w-full"
                                        placeholder="acme.example.com"
                                    />
                                </div>

                                <label className="flex items-center">
                                    <Checkbox
                                        checked={domainForm.data.is_primary}
                                        onChange={(event) =>
                                            domainForm.setData(
                                                'is_primary',
                                                event.target.checked,
                                            )
                                        }
                                    />
                                    <span className="ms-2 text-sm text-gray-600">
                                        Make this the primary domain
                                    </span>
                                </label>

                                <PrimaryButton disabled={domainForm.processing}>
                                    Add domain
                                </PrimaryButton>
                            </form>
                        )}

                        <table className="min-w-full divide-y divide-gray-200 text-sm">
                            <thead className="bg-gray-50 text-left text-xs uppercase tracking-wider text-gray-500">
                                <tr>
                                    <th className="px-6 py-3 font-medium">
                                        Domain
                                    </th>
                                    <th className="px-6 py-3 font-medium">
                                        Primary
                                    </th>
                                    {abilities.manageDomains && (
                                        <th className="px-6 py-3 font-medium">
                                            Actions
                                        </th>
                                    )}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200">
                                {tenant.domains.map((domain) => (
                                    <tr key={domain.id}>
                                        <td className="px-6 py-4 text-gray-900">
                                            {domain.is_primary && (
                                                <span
                                                    title="Primary"
                                                    aria-label="Primary domain"
                                                >
                                                    ★{' '}
                                                </span>
                                            )}
                                            {domain.domain}
                                        </td>
                                        <td className="px-6 py-4 text-gray-700">
                                            {domain.is_primary ? 'Yes' : 'No'}
                                        </td>
                                        {abilities.manageDomains && (
                                            <td className="space-x-3 px-6 py-4">
                                                {!domain.is_primary && (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            router.post(
                                                                route(
                                                                    'central.tenants.domains.primary',
                                                                    [
                                                                        tenant.id,
                                                                        domain.id,
                                                                    ],
                                                                ),
                                                                {},
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            )
                                                        }
                                                        className="text-indigo-600 hover:text-indigo-800"
                                                    >
                                                        Set primary
                                                    </button>
                                                )}
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        router.delete(
                                                            route(
                                                                'central.tenants.domains.destroy',
                                                                [
                                                                    tenant.id,
                                                                    domain.id,
                                                                ],
                                                            ),
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                    className="text-red-600 hover:text-red-800"
                                                >
                                                    Remove
                                                </button>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </section>

                    <Link
                        href={route('central.tenants.index')}
                        className="text-sm text-gray-600 hover:text-gray-900"
                    >
                        Back to tenants
                    </Link>
                </div>
            </div>

            <Modal
                show={confirmingDelete}
                onClose={() => setConfirmingDelete(false)}
            >
                <form onSubmit={deleteTenant} className="p-6">
                    <h2 className="text-lg font-medium text-gray-900">
                        Delete {tenant.name}
                    </h2>

                    <p className="mt-2 text-sm text-gray-600">
                        Type{' '}
                        <span className="font-medium text-gray-900">
                            {tenant.name}
                        </span>{' '}
                        to confirm. This drops the tenant database.
                    </p>

                    <div className="mt-4">
                        <InputLabel
                            htmlFor="confirmation"
                            value="Tenant name"
                        />

                        <TextInput
                            id="confirmation"
                            value={deleteForm.data.name}
                            onChange={(event) =>
                                deleteForm.setData('name', event.target.value)
                            }
                            className="mt-1 block w-full"
                            placeholder={tenant.name}
                            isFocused
                        />

                        <InputError message={nameError} className="mt-2" />
                    </div>

                    <div className="mt-6 flex justify-end gap-3">
                        <SecondaryButton
                            onClick={() => setConfirmingDelete(false)}
                        >
                            Cancel
                        </SecondaryButton>

                        <DangerButton disabled={deleteForm.processing}>
                            Delete
                        </DangerButton>
                    </div>
                </form>
            </Modal>
        </CentralLayout>
    );
}

function confirmPost(message, url) {
    if (confirm(message)) {
        router.post(url);
    }
}

function Detail({ label, value }) {
    return (
        <div className="grid gap-1 px-6 py-4 sm:grid-cols-3">
            <dt className="text-sm font-medium text-gray-500">{label}</dt>
            <dd className="text-sm text-gray-900 sm:col-span-2">{value}</dd>
        </div>
    );
}

function StatusBadge({ status }) {
    const suspended = status === 'suspended';

    return (
        <span
            className={
                'inline-flex rounded-full px-2 py-0.5 text-xs font-medium ' +
                (suspended
                    ? 'bg-amber-100 text-amber-800'
                    : 'bg-green-100 text-green-800')
            }
        >
            {suspended ? 'Suspended' : 'Active'}
        </span>
    );
}
