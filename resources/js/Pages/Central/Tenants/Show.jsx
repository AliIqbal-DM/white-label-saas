import Checkbox from '@/Components/Checkbox';
import ConfirmDialog from '@/Components/ConfirmDialog';
import CustomDomainDnsHint from '@/Components/CustomDomainDnsHint';
import InputLabel from '@/Components/InputLabel';
import ListRegion from '@/Components/ListRegion';
import PageHeader from '@/Components/PageHeader';
import PrimaryButton from '@/Components/PrimaryButton';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge from '@/Components/StatusBadge';
import TextInput from '@/Components/TextInput';
import CentralLayout from '@/Layouts/CentralLayout';
import { useListState } from '@/lib/useListState';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Star } from 'lucide-react';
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
    const [pendingPost, setPendingPost] = useState(null);
    const [removingDomain, setRemovingDomain] = useState(null);
    const actionForm = useForm({});
    const removeDomainForm = useForm({});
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

    const confirmLoginAs = () => {
        // Inertia::location answers with 409 and X-Inertia-Location.
        // The client follows that as a full visit to the tenant host.
        impersonateForm.post(route('central.tenants.impersonate-owner', tenant.id));
    };

    const canLogInAs = abilities.impersonate && tenant.status === 'active' && owner;
    const userList = useListState(users.length);
    const usersFiltered = userSearch !== '';

    const retryProvisioning = (event) => {
        event.preventDefault();

        retryForm.post(route('central.tenants.provisioning.retry', tenant.id));
    };

    return (
        <CentralLayout>
            <Head title={tenant.name} />

            <div className="ui-page">
                <PageHeader
                    title={tenant.name}
                    description={tenant.id}
                    actions={
                        <>
                            {auditUrl && (
                                <Link
                                    href={auditUrl}
                                    className="inline-flex min-h-11 items-center text-sm font-medium text-text underline-offset-2 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                                >
                                    Impersonation history
                                </Link>
                            )}
                            {abilities.update && (
                                <Link
                                    href={route('central.tenants.edit', tenant.id)}
                                    className="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-md border border-border bg-surface px-4 text-sm font-semibold text-text shadow-sm transition-colors duration-200 hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                                >
                                    Edit
                                </Link>
                            )}
                            {abilities.suspend && tenant.status === 'active' && (
                                <SecondaryButton
                                    type="button"
                                    onClick={() =>
                                        setPendingPost({
                                            title: `Suspend ${tenant.name}?`,
                                            message: `${tenant.name} cannot be signed into until it is reactivated.`,
                                            confirmLabel: 'Suspend',
                                            tone: 'danger',
                                            url: route('central.tenants.suspend', tenant.id),
                                        })
                                    }
                                >
                                    Suspend
                                </SecondaryButton>
                            )}
                            {abilities.reactivate && tenant.status === 'suspended' && (
                                <PrimaryButton
                                    type="button"
                                    onClick={() =>
                                        setPendingPost({
                                            title: `Reactivate ${tenant.name}?`,
                                            message: `People can sign in to ${tenant.name} again.`,
                                            confirmLabel: 'Reactivate',
                                            tone: 'default',
                                            url: route('central.tenants.reactivate', tenant.id),
                                        })
                                    }
                                >
                                    Reactivate
                                </PrimaryButton>
                            )}
                            {abilities.delete && (
                                <button
                                    type="button"
                                    onClick={() => setConfirmingDelete(true)}
                                    className="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-md bg-danger px-4 text-sm font-semibold text-white transition-colors duration-200 hover:opacity-90 focus:outline-none focus-visible:ring-2 focus-visible:ring-danger focus-visible:ring-offset-2"
                                >
                                    Delete
                                </button>
                            )}
                        </>
                    }
                />
                <div className="space-y-6">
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
                                        <PrimaryButton processing={retryForm.processing}>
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

                    <section className="ui-card">
                        <dl className="divide-y divide-gray-200">
                            <Detail label="Name" value={tenant.name} />
                            <Detail label="Id" value={tenant.id} />
                            <div className="grid gap-1 px-6 py-4 sm:grid-cols-3">
                                <dt className="text-sm font-medium text-gray-500">
                                    Status
                                </dt>
                                <dd className="sm:col-span-2">
                                    <StatusBadge
                                        status={tenant.status === 'provisioning' ? 'provisioning' : tenant.status}
                                        label={tenant.status === 'provisioning' ? 'Setting up…' : undefined}
                                        detail={
                                            tenant.status === 'provisioning'
                                                ? stepLabel(tenant.provisioning_step)
                                                : undefined
                                        }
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

                    <section className="ui-card">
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

                                <PrimaryButton processing={domainForm.processing}>
                                    Add domain
                                </PrimaryButton>
                            </form>
                        )}

                        <ResponsiveTable
                            caption="Domains"
                            rows={tenant.domains}
                            rowKey={(domain) => domain.id}
                            columns={[
                                {
                                    key: 'domain',
                                    header: 'Domain',
                                    cell: (domain) => (
                                        <>
                                            {domain.is_primary && (
                                                <Star
                                                    className="me-1 inline h-3.5 w-3.5 text-warning"
                                                    aria-label="Primary domain"
                                                />
                                            )}
                                            <span className="break-all">{domain.domain}</span>
                                            {!domain.is_subdomain && (
                                                <div className="mt-1">
                                                    <CustomDomainDnsHint
                                                        domain={domain.domain}
                                                        dnsTarget={dnsTarget}
                                                    />
                                                </div>
                                            )}
                                        </>
                                    ),
                                },
                                {
                                    key: 'primary',
                                    header: 'Primary',
                                    cell: (domain) => (domain.is_primary ? 'Yes' : 'No'),
                                },
                                ...(domainsEditable
                                    ? [
                                          {
                                              key: 'actions',
                                              header: 'Actions',
                                              cell: (domain) => (
                                                  <div className="flex flex-wrap gap-x-4">
                                                      {!domain.is_primary && (
                                                          <button
                                                              type="button"
                                                              onClick={() =>
                                                                  router.post(
                                                                      route('central.tenants.domains.primary', [
                                                                          tenant.id,
                                                                          domain.id,
                                                                      ]),
                                                                      {},
                                                                      { preserveScroll: true },
                                                                  )
                                                              }
                                                              className="inline-flex min-h-11 cursor-pointer items-center font-medium text-info hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-focus"
                                                          >
                                                              Set primary
                                                          </button>
                                                      )}
                                                      <button
                                                          type="button"
                                                          onClick={() => setRemovingDomain(domain)}
                                                          className="inline-flex min-h-11 cursor-pointer items-center font-medium text-danger hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-danger"
                                                      >
                                                          Remove
                                                      </button>
                                                  </div>
                                              ),
                                          },
                                      ]
                                    : []),
                            ]}
                        />
                    </section>

                    {usersReady && owner && (
                        <section className="ui-card">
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
                        <section className="ui-card">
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

                    <section className="ui-card">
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
                            className="flex flex-col gap-3 border-b border-border px-4 py-4 sm:flex-row sm:items-end sm:px-6"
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
                            <PrimaryButton processing={userQuery.processing}>
                                Search
                            </PrimaryButton>
                        </form>

                        <ListRegion
                            status={userList.status}
                            onRetry={userList.retry}
                            emptyTitle={usersFiltered ? 'No users match these filters' : 'No users yet'}
                            emptyMessage={
                                usersFiltered
                                    ? 'No users match that search.'
                                    : 'Users appear here once someone is added.'
                            }
                            emptyAction={
                                usersFiltered
                                    ? {
                                          label: 'Clear filters',
                                          onClick: () => {
                                              userQuery.setData('search', '');
                                              userQuery.get(route('central.tenants.show', tenant.id), {
                                                  preserveState: true,
                                                  preserveScroll: true,
                                                  replace: true,
                                              });
                                          },
                                      }
                                    : undefined
                            }
                        >
                            <ResponsiveTable
                                caption="Tenant users"
                                rows={users}
                                rowKey={(user) => user.id}
                                columns={[
                                    { key: 'name', header: 'Name', cell: (user) => user.name },
                                    {
                                        key: 'email',
                                        header: 'Email',
                                        cell: (user) => <span className="break-all">{user.email}</span>,
                                    },
                                    {
                                        key: 'role',
                                        header: 'Role',
                                        cell: (user) => (
                                            <StatusBadge status={user.role === 'admin' ? 'admin' : 'user'} />
                                        ),
                                    },
                                ]}
                            />
                        </ListRegion>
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

            <ConfirmDialog
                open={confirmingDelete}
                title={`Delete ${tenant.name}`}
                message={
                    <>
                        Type <span className="font-medium text-text">{tenant.name}</span> to confirm. This drops the
                        tenant database.
                    </>
                }
                confirmLabel="Delete"
                tone="danger"
                requireText={tenant.name}
                processing={deleteForm.processing}
                error={nameError}
                onClose={() => setConfirmingDelete(false)}
                onConfirm={(typed) => {
                    deleteForm.transform(() => ({ name: typed }));
                    deleteForm.delete(route('central.tenants.destroy', tenant.id));
                }}
            />

            <ConfirmDialog
                open={confirmingOwner}
                title={`Log in as ${owner?.name}`}
                message={`You will open ${tenant.name} as the owner, ${owner?.name}. The link works once and expires in a minute.`}
                confirmLabel="Log in as owner"
                processing={impersonateForm.processing}
                onClose={() => setConfirmingOwner(false)}
                onConfirm={confirmLoginAs}
            />

            <ConfirmDialog
                open={pendingPost !== null}
                title={pendingPost?.title}
                message={pendingPost?.message}
                confirmLabel={pendingPost?.confirmLabel}
                tone={pendingPost?.tone}
                processing={actionForm.processing}
                onClose={() => setPendingPost(null)}
                onConfirm={() => {
                    actionForm.post(pendingPost.url, {
                        preserveScroll: true,
                        onFinish: () => setPendingPost(null),
                    });
                }}
            />

            <ConfirmDialog
                open={removingDomain !== null}
                title={`Remove ${removingDomain?.domain ?? 'this domain'}?`}
                message="The domain will stop serving this tenant."
                confirmLabel="Remove"
                tone="danger"
                processing={removeDomainForm.processing}
                onClose={() => setRemovingDomain(null)}
                onConfirm={() => {
                    removeDomainForm.delete(
                        route('central.tenants.domains.destroy', [tenant.id, removingDomain.id]),
                        {
                            preserveScroll: true,
                            onFinish: () => setRemovingDomain(null),
                        },
                    );
                }}
            />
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

    return (
        <>
        <section className="ui-card">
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

        <ConfirmDialog
            open={confirmingReset}
            title="Reset the owner's password"
            message="This generates a new password and signs the owner out. Their previous password stops working. Reveal the new one to share it."
            confirmLabel="Reset password"
            processing={resetForm.processing}
            onClose={() => setConfirmingReset(false)}
            onConfirm={() => {
                resetForm.post(route('central.tenants.credentials.reset', tenantId), {
                    preserveScroll: true,
                    onFinish: () => setConfirmingReset(false),
                });
            }}
        />
        </>
    );
}

function Detail({ label, value }) {
    return (
        <div className="grid gap-1 px-6 py-4 sm:grid-cols-3">
            <dt className="text-sm font-medium text-gray-500">{label}</dt>
            <dd className="text-sm text-gray-900 sm:col-span-2">{value}</dd>
        </div>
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
