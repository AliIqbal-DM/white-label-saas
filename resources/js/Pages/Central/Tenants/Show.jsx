import Checkbox from '@/Components/Checkbox';
import CustomDomainDnsHint from '@/Components/CustomDomainDnsHint';
import DangerButton from '@/Components/DangerButton';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import CentralLayout from '@/Layouts/CentralLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

export default function Show({
    tenant,
    abilities,
    brandingUrl,
    auditUrl = null,
    owner = null,
    users = [],
    userSearch = '',
    dnsTarget = '',
    credentials = null,
}) {
    const { errors } = usePage().props;
    const [confirmingDelete, setConfirmingDelete] = useState(
        Boolean(errors.name),
    );
    const [confirmingOwner, setConfirmingOwner] = useState(false);
    const userQuery = useForm({
        search: userSearch,
    });
    const impersonateForm = useForm({});
    const deleteForm = useForm({
        name: '',
    });
    const retryForm = useForm({});
    const domainsEditable = abilities.manageDomains && tenant.status === 'active';
    const usersReady = tenant.status === 'active' || tenant.status === 'suspended';

    useEffect(() => {
        if (tenant.status !== 'provisioning') {
            return undefined;
        }

        const timer = window.setInterval(() => {
            router.reload({ only: ['tenant', 'credentials', 'abilities'] });
        }, 3000);

        return () => window.clearInterval(timer);
    }, [tenant.status]);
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

    const searchUsers = (event) => {
        event.preventDefault();

        userQuery.get(route('central.tenants.show', tenant.id), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const confirmLoginAs = (event) => {
        event.preventDefault();

        // Inertia::location answers with 409 and X-Inertia-Location.
        // The client follows that as a full visit to the tenant host.
        impersonateForm.post(route('central.tenants.impersonate-owner', tenant.id));
    };

    const canLogInAs = abilities.impersonate && tenant.status === 'active' && owner;

    const retryProvisioning = (event) => {
        event.preventDefault();

        retryForm.post(route('central.tenants.provisioning.retry', tenant.id));
    };

    return (
        <CentralLayout
            header={
                <div className="flex items-center justify-between gap-4">
                    <h2 className="text-xl font-semibold leading-tight text-gray-800">
                        {tenant.name}
                    </h2>

                    <div className="flex items-center gap-3">
                        {auditUrl && (
                            <Link
                                href={auditUrl}
                                className="text-sm font-medium text-gray-700 hover:text-gray-900"
                            >
                                Impersonation history
                            </Link>
                        )}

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
                    {tenant.status === 'failed' && (
                        <section
                            role="alert"
                            className="overflow-hidden border border-red-200 bg-white shadow-sm sm:rounded-lg"
                        >
                            <div className="border-b border-red-100 bg-red-50 px-6 py-4">
                                <h3 className="text-base font-semibold text-red-900">
                                    Setup failed
                                </h3>
                                <p className="mt-1 text-sm text-red-800">
                                    {stepLabel(tenant.provisioning_step)}
                                </p>
                            </div>
                            <div className="px-6 py-4">
                                <p className="text-sm text-gray-800">
                                    {tenant.provisioning_error}
                                </p>
                                {abilities.retryProvisioning && (
                                    <form
                                        onSubmit={retryProvisioning}
                                        className="mt-4"
                                    >
                                        <PrimaryButton
                                            disabled={retryForm.processing}
                                        >
                                            Retry
                                        </PrimaryButton>
                                    </form>
                                )}
                            </div>
                        </section>
                    )}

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
                                    <StatusBadge
                                        status={tenant.status}
                                        step={tenant.provisioning_step}
                                    />
                                </dd>
                            </div>
                            <Detail label="Created" value={tenant.created_at} />
                        </dl>
                    </section>

                    {credentials && (
                        <FirstAdminCredentials
                            tenantId={tenant.id}
                            credentials={credentials}
                            canReveal={abilities.revealCredentials}
                            canReset={abilities.resetCredentials}
                        />
                    )}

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

                        {domainsEditable && (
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
                                    {domainsEditable && (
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
                                            {!domain.is_subdomain && (
                                                <div className="mt-1">
                                                    <CustomDomainDnsHint
                                                        domain={domain.domain}
                                                        dnsTarget={dnsTarget}
                                                    />
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-6 py-4 text-gray-700">
                                            {domain.is_primary ? 'Yes' : 'No'}
                                        </td>
                                        {domainsEditable && (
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

                    {usersReady && owner && (
                        <section className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                            <div className="border-b border-gray-200 px-6 py-4">
                                <h3 className="text-base font-semibold text-gray-900">
                                    Owner
                                </h3>
                            </div>
                            <div className="flex flex-col gap-4 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                                <div className="min-w-0">
                                    <p className="break-words text-sm font-medium text-gray-900">
                                        {owner.name}
                                    </p>
                                    <p className="break-all text-sm text-gray-600">
                                        {owner.email}
                                    </p>
                                </div>
                                {canLogInAs && (
                                    <PrimaryButton
                                        type="button"
                                        className="cursor-pointer justify-center"
                                        onClick={() => setConfirmingOwner(true)}
                                    >
                                        Log in as owner
                                    </PrimaryButton>
                                )}
                            </div>
                            {abilities.impersonate && tenant.status === 'suspended' && (
                                <p className="px-6 pb-4 text-sm text-gray-600">
                                    Reactivate this tenant to log in as the owner.
                                </p>
                            )}
                        </section>
                    )}

                    {usersReady && !owner && (
                        <section className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                            <div className="border-b border-gray-200 px-6 py-4">
                                <h3 className="text-base font-semibold text-gray-900">
                                    Owner
                                </h3>
                            </div>
                            <p className="px-6 py-4 text-sm text-gray-600">
                                This tenant has no owner.
                            </p>
                        </section>
                    )}

                    <section className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        <div className="border-b border-gray-200 px-6 py-4">
                            <h3 className="text-base font-semibold text-gray-900">
                                Tenant users
                            </h3>
                        </div>

                        {!usersReady && (
                            <p className="px-6 py-4 text-sm text-gray-600">
                                Users appear here once setup finishes.
                            </p>
                        )}

                        {usersReady && (
                        <>
                        <form
                            onSubmit={searchUsers}
                            className="flex items-end gap-3 border-b border-gray-200 px-6 py-4"
                        >
                            <div className="flex-1">
                                <InputLabel
                                    htmlFor="user-search"
                                    value="Search by name or email"
                                />
                                <TextInput
                                    id="user-search"
                                    value={userQuery.data.search}
                                    onChange={(event) =>
                                        userQuery.setData(
                                            'search',
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1 block w-full"
                                />
                            </div>
                            <PrimaryButton disabled={userQuery.processing}>
                                Search
                            </PrimaryButton>
                        </form>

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
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-200">
                                {users.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={3}
                                            className="px-6 py-4 text-gray-500"
                                        >
                                            No users match that search.
                                        </td>
                                    </tr>
                                ) : (
                                    users.map((user) => (
                                        <tr key={user.id}>
                                            <td className="px-6 py-4 text-gray-900">
                                                {user.name}
                                            </td>
                                            <td className="break-all px-6 py-4 text-gray-700">
                                                {user.email}
                                            </td>
                                            <td className="px-6 py-4">
                                                <UserRoleBadge role={user.role} />
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                        </>
                        )}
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

            <Modal
                show={confirmingOwner}
                onClose={() => setConfirmingOwner(false)}
            >
                <form onSubmit={confirmLoginAs} className="p-6">
                    <h2 className="text-lg font-medium text-gray-900">
                        Log in as {owner?.name}
                    </h2>

                    <p className="mt-2 text-sm text-gray-600">
                        You will open {tenant.name} as the owner, {owner?.name}.
                        The link works once and expires in a minute.
                    </p>

                    <div className="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <SecondaryButton
                            type="button"
                            onClick={() => setConfirmingOwner(false)}
                            className="cursor-pointer justify-center"
                        >
                            Cancel
                        </SecondaryButton>

                        <PrimaryButton
                            disabled={impersonateForm.processing}
                            className="cursor-pointer justify-center"
                        >
                            Log in as owner
                        </PrimaryButton>
                    </div>
                </form>
            </Modal>
        </CentralLayout>
    );
}

function FirstAdminCredentials({ tenantId, credentials, canReveal, canReset }) {
    const [password, setPassword] = useState(null);
    const [visible, setVisible] = useState(false);
    const [copied, setCopied] = useState(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);
    const [confirmingReset, setConfirmingReset] = useState(false);
    const resetForm = useForm({});
    const hideTimer = useRef(null);
    const copiedTimer = useRef(null);

    useEffect(() => {
        return () => {
            window.clearTimeout(hideTimer.current);
            window.clearTimeout(copiedTimer.current);
        };
    }, []);

    function forgetSoon() {
        window.clearTimeout(hideTimer.current);
        hideTimer.current = window.setTimeout(() => {
            setVisible(false);
            setPassword(null);
        }, 30000);
    }

    function markCopied(which) {
        setCopied(which);
        window.clearTimeout(copiedTimer.current);
        copiedTimer.current = window.setTimeout(() => setCopied(null), 2000);
    }

    async function revealedPassword() {
        if (password) {
            return password;
        }

        const response = await window.axios.post(
            route('central.tenants.credentials.reveal', tenantId),
        );

        return response.data.password;
    }

    async function reveal() {
        setBusy(true);
        setError(null);

        try {
            const value = await revealedPassword();
            setPassword(value);
            setVisible(true);
            forgetSoon();
        } catch {
            setError('The password could not be revealed.');
        } finally {
            setBusy(false);
        }
    }

    function hide() {
        window.clearTimeout(hideTimer.current);
        setVisible(false);
        setPassword(null);
    }

    async function copyText(value, which) {
        await navigator.clipboard.writeText(value);
        markCopied(which);
    }

    async function copyPassword() {
        setBusy(true);
        setError(null);

        try {
            const value = await revealedPassword();

            if (!visible) {
                setPassword(value);
                setVisible(true);
                forgetSoon();
            }

            await copyText(value, 'password');
        } catch {
            setError('The password could not be copied.');
        } finally {
            setBusy(false);
        }
    }

    async function copyLoginUrl() {
        if (!credentials.login_url) {
            return;
        }

        try {
            await copyText(credentials.login_url, 'url');
        } catch {
            setError('The login URL could not be copied.');
        }
    }

    const confirmReset = (event) => {
        event.preventDefault();

        resetForm.post(route('central.tenants.credentials.reset', tenantId), {
            preserveScroll: true,
            onFinish: () => setConfirmingReset(false),
        });
    };

    return (
        <>
        <section className="overflow-hidden bg-white shadow-sm sm:rounded-lg">
            <div className="border-b border-gray-200 px-4 py-4 sm:px-6">
                <h3 className="text-base font-semibold text-gray-900">
                    First admin credentials
                </h3>
            </div>

            <div className="space-y-4 px-4 py-4 sm:px-6">
                {!credentials.available && (
                    <div className="space-y-4">
                        <p className="text-sm text-gray-700">
                            Credentials no longer available. The admin has set their own password.
                        </p>
                        {canReset && (
                            <SecondaryButton
                                type="button"
                                onClick={() => setConfirmingReset(true)}
                                className="cursor-pointer"
                            >
                                Reset password
                            </SecondaryButton>
                        )}
                    </div>
                )}

                {credentials.available && (
                    <>
                        <div className="min-w-0">
                            <p className="text-sm font-medium text-gray-500">
                                Login URL
                            </p>
                            <div className="mt-1 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                <p className="min-w-0 break-all text-sm text-gray-900">
                                    {credentials.login_url}
                                </p>
                                <SecondaryButton
                                    type="button"
                                    onClick={copyLoginUrl}
                                    className="cursor-pointer justify-center"
                                >
                                    {copied === 'url' ? 'Copied' : 'Copy'}
                                </SecondaryButton>
                            </div>
                        </div>

                        <div>
                            <p className="text-sm font-medium text-gray-500">
                                Email
                            </p>
                            <p className="mt-1 break-all text-sm text-gray-900">
                                {credentials.email}
                            </p>
                        </div>

                        <div>
                            <p className="text-sm font-medium text-gray-500">
                                Password
                            </p>
                            <div className="mt-1 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                <p
                                    className="min-w-0 break-all font-mono text-sm text-gray-900"
                                    aria-live="polite"
                                >
                                    <span className="sr-only">
                                        {visible ? 'Revealed password' : 'Password hidden'}
                                    </span>
                                    {visible ? password : '••••••••'}
                                </p>
                                {canReveal ? (
                                    <div className="flex flex-wrap gap-2">
                                        {visible ? (
                                            <SecondaryButton
                                                type="button"
                                                onClick={hide}
                                                className="cursor-pointer"
                                            >
                                                Hide
                                            </SecondaryButton>
                                        ) : (
                                            <SecondaryButton
                                                type="button"
                                                onClick={reveal}
                                                disabled={busy}
                                                className="cursor-pointer"
                                            >
                                                Reveal
                                            </SecondaryButton>
                                        )}
                                        <SecondaryButton
                                            type="button"
                                            onClick={copyPassword}
                                            disabled={busy}
                                            className="cursor-pointer"
                                        >
                                            {copied === 'password' ? 'Copied' : 'Copy'}
                                        </SecondaryButton>
                                    </div>
                                ) : (
                                    <p className="text-sm text-gray-600">
                                        Only super admins can reveal the password.
                                    </p>
                                )}
                            </div>
                        </div>
                    </>
                )}

                {copied && (
                    <p role="status" className="sr-only">
                        Copied
                    </p>
                )}

                {error && (
                    <p role="alert" className="text-sm text-red-700">
                        {error}
                    </p>
                )}
            </div>
        </section>

        <Modal
            show={confirmingReset}
            onClose={() => setConfirmingReset(false)}
        >
            <form onSubmit={confirmReset} className="p-6">
                <h2 className="text-lg font-medium text-gray-900">
                    Reset the owner's password
                </h2>

                <p className="mt-2 text-sm text-gray-600">
                    This generates a new password and signs the owner out.
                    Their previous password stops working. Reveal the new
                    one to share it.
                </p>

                <div className="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <SecondaryButton
                        type="button"
                        onClick={() => setConfirmingReset(false)}
                        className="cursor-pointer justify-center"
                    >
                        Cancel
                    </SecondaryButton>

                    <PrimaryButton
                        disabled={resetForm.processing}
                        className="cursor-pointer justify-center"
                    >
                        Reset password
                    </PrimaryButton>
                </div>
            </form>
        </Modal>
        </>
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

function UserRoleBadge({ role }) {
    const admin = role === 'admin';

    return (
        <span
            className={
                'inline-flex rounded-full px-2 py-0.5 text-xs font-medium ' +
                (admin
                    ? 'bg-indigo-100 text-indigo-800'
                    : 'bg-gray-100 text-gray-700')
            }
        >
            {admin ? 'Admin' : 'User'}
        </span>
    );
}

const stepLabels = {
    database: 'Creating the database',
    migrations: 'Running migrations',
    admin: 'Creating the admin',
    branding: 'Applying branding',
};

function stepLabel(step) {
    if (!step) {
        return 'Waiting to start';
    }

    return stepLabels[step] ?? step;
}

function StatusBadge({ status, step }) {
    if (status === 'provisioning') {
        return (
            <span role="status" className="inline-flex items-center gap-2">
                <span className="inline-flex rounded-full bg-sky-100 px-2 py-0.5 text-xs font-medium text-sky-900">
                    Setting up…
                </span>
                <span className="text-sm text-gray-600">{stepLabel(step)}</span>
            </span>
        );
    }

    const styles = {
        active: 'bg-green-100 text-green-800',
        suspended: 'bg-amber-100 text-amber-800',
        failed: 'bg-red-100 text-red-800',
    };
    const labels = {
        active: 'Active',
        suspended: 'Suspended',
        failed: 'Failed',
    };

    return (
        <span
            className={
                'inline-flex rounded-full px-2 py-0.5 text-xs font-medium ' +
                (styles[status] ?? 'bg-gray-100 text-gray-700')
            }
        >
            {labels[status] ?? status}
        </span>
    );
}
