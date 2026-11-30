import CustomDomainDnsHint from '@/Components/CustomDomainDnsHint';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import CentralLayout from '@/Layouts/CentralLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';

// A tenant id suggested from the name. The subdomain label copies this id.
function suggestId(name) {
    return name
        .trim()
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 50)
        .replace(/-+$/g, '');
}

function hostname(row, centralDomain) {
    if (row.type === 'subdomain') {
        const label = row.label.trim().toLowerCase();

        return label === '' ? '' : `${label}.${centralDomain}`;
    }

    return row.domain.trim().toLowerCase();
}

function firstMessages(errors) {
    return Object.fromEntries(
        Object.entries(errors ?? {}).map(([key, value]) => [
            key,
            Array.isArray(value) ? value.filter(Boolean).join(' ') : value,
        ]),
    );
}

// Earliest step that owns one of the error keys. admin.name must not match name.
function firstInvalidStep(keys) {
    const order = [
        ['id', 'details'],
        ['name', 'details'],
        ['domains', 'domains'],
        ['admin', 'admin'],
        ['branding', 'branding'],
    ];

    for (const [prefix, step] of order) {
        if (keys.some((key) => key === prefix || key.startsWith(`${prefix}.`))) {
            return step;
        }
    }

    return 'details';
}

function initialDomains(draft, label) {
    if (!Array.isArray(draft?.domains) || draft.domains.length === 0) {
        return [{ type: 'subdomain', label, domain: '', is_primary: true }];
    }

    const rows = draft.domains.map((row) => ({
        type: row.type === 'custom' ? 'custom' : 'subdomain',
        label: row.label ?? '',
        domain: row.type === 'custom' ? (row.domain ?? '') : '',
        is_primary: Boolean(row.is_primary),
    }));

    if (!rows.some((row) => row.is_primary)) {
        rows[0].is_primary = true;
    }

    return rows;
}

export default function Create({ steps, centralDomain, dnsTarget, draft, resumeStep, defaults }) {
    const page = usePage();
    const startingStep = steps.some((step) => step.key === resumeStep)
        ? resumeStep
        : steps[0].key;

    const startingId = draft?.id ?? suggestId(draft?.name ?? '');
    const labelSuggestion = useRef(startingId);

    const [stepKey, setStepKey] = useState(startingStep);
    const [name, setName] = useState(draft?.name ?? '');
    const [id, setId] = useState(startingId);
    const [idTouched, setIdTouched] = useState((draft?.id ?? '') !== '');
    const [domains, setDomains] = useState(() => initialDomains(draft, startingId));
    const [branding, setBranding] = useState({
        app_name: draft?.branding?.app_name ?? '',
        primary_color: draft?.branding?.primary_color ?? defaults.primary_color,
        accent_color: draft?.branding?.accent_color ?? defaults.accent_color,
        support_email: draft?.branding?.support_email ?? '',
    });
    const [admin, setAdmin] = useState({
        name: draft?.admin?.name ?? '',
        email: draft?.admin?.email ?? '',
        password: '',
        password_confirmation: '',
    });
    const [brandingSkipped, setBrandingSkipped] = useState(
        () => draft != null && draft.branding == null,
    );
    const [errors, setErrors] = useState(() => firstMessages(page.props.errors));
    const [validating, setValidating] = useState(false);
    const [submitting, setSubmitting] = useState(false);

    const index = Math.max(steps.findIndex((step) => step.key === stepKey), 0);
    const step = steps[index];

    function payloadFor(key) {
        if (key === 'details') {
            return { step: 'details', id, name };
        }

        if (key === 'domains') {
            return { step: 'domains', domains };
        }

        if (key === 'branding') {
            return { step: 'branding', branding };
        }

        if (key === 'admin') {
            return { step: 'admin', admin };
        }

        const payload = { id, name, domains, admin };

        if (!brandingSkipped) {
            payload.branding = branding;
        }

        return payload;
    }

    // Keep the first subdomain in step with the id until the admin edits that label.
    function syncLabel(nextId) {
        const previous = labelSuggestion.current;

        setDomains((rows) =>
            rows.map((row, rowIndex) => {
                if (rowIndex !== 0 || row.type !== 'subdomain') {
                    return row;
                }

                if (row.label === '' || row.label === previous) {
                    return { ...row, label: nextId };
                }

                return row;
            }),
        );
        labelSuggestion.current = nextId;
    }

    function changeName(value) {
        setName(value);

        if (!idTouched) {
            const nextId = suggestId(value);
            setId(nextId);
            syncLabel(nextId);
        }
    }

    function changeId(value) {
        setIdTouched(true);
        setId(value);
        syncLabel(value);
    }

    async function next(event) {
        event.preventDefault();
        setValidating(true);
        setErrors({});

        try {
            await window.axios.post(
                route('central.tenants.create.validate'),
                payloadFor(step.key),
            );

            if (step.key === 'branding') {
                setBrandingSkipped(false);
            }

            if (step.key === 'domains' && branding.app_name.trim() === '') {
                setBranding((current) => ({ ...current, app_name: name.trim() }));
            }

            const following = steps[index + 1];

            if (following) {
                setStepKey(following.key);
            }
        } catch (error) {
            if (error.response?.status === 422) {
                setErrors(firstMessages(error.response.data.errors));

                return;
            }

            throw error;
        } finally {
            setValidating(false);
        }
    }

    async function skipBranding(event) {
        event.preventDefault();
        setValidating(true);
        setErrors({});

        try {
            await window.axios.post(route('central.tenants.create.validate'), {
                step: 'branding',
            });

            setBrandingSkipped(true);

            const following = steps[index + 1];

            if (following) {
                setStepKey(following.key);
            }
        } catch (error) {
            if (error.response?.status === 422) {
                setErrors(firstMessages(error.response.data.errors));

                return;
            }

            throw error;
        } finally {
            setValidating(false);
        }
    }

    function create(event) {
        event.preventDefault();
        setErrors({});

        router.post(route('central.tenants.store'), payloadFor('store'), {
            // Keep the password in memory when the server rejects a step.
            // A provisioning failure has no validation errors, so the page
            // remounts from the draft, which does not include the password.
            preserveState: (nextPage) =>
                Object.keys(nextPage.props.errors ?? {}).length > 0,
            onStart: () => setSubmitting(true),
            onFinish: () => setSubmitting(false),
            onError: (pageErrors) => {
                const messages = firstMessages(pageErrors);

                setErrors(messages);
                setStepKey(firstInvalidStep(Object.keys(messages)));
            },
        });
    }

    function updateDomain(rowIndex, changes) {
        setDomains((rows) =>
            rows.map((row, index) =>
                index === rowIndex ? { ...row, ...changes } : row,
            ),
        );
    }

    function setPrimary(rowIndex) {
        setDomains((rows) =>
            rows.map((row, index) => ({
                ...row,
                is_primary: index === rowIndex,
            })),
        );
    }

    function addDomain() {
        setDomains((rows) => [
            ...rows,
            { type: 'subdomain', label: '', domain: '', is_primary: false },
        ]);
    }

    function removeDomain(rowIndex) {
        setDomains((rows) => {
            const next = rows.filter((_, index) => index !== rowIndex);

            if (next.length > 0 && !next.some((row) => row.is_primary)) {
                next[0] = { ...next[0], is_primary: true };
            }

            return next;
        });
    }

    // The server sends the step list. Each step key has a panel here.
    const panels = {
        details: (
            <Details
                name={name}
                id={id}
                onName={changeName}
                onId={changeId}
                nameError={errors.name}
                idError={errors.id}
            />
        ),
        domains: (
            <Domains
                domains={domains}
                centralDomain={centralDomain}
                dnsTarget={dnsTarget}
                errors={errors}
                updateDomain={updateDomain}
                setPrimary={setPrimary}
                addDomain={addDomain}
                removeDomain={removeDomain}
            />
        ),
        admin: (
            <Admin
                admin={admin}
                setAdmin={setAdmin}
                errors={errors}
            />
        ),
        branding: (
            <Branding
                branding={branding}
                setBranding={setBranding}
                errors={errors}
            />
        ),
        review: (
            <Review
                name={name}
                id={id}
                domains={domains}
                branding={branding}
                admin={admin}
                centralDomain={centralDomain}
                brandingSkipped={brandingSkipped}
                passwordMissing={admin.password === ''}
                onEdit={setStepKey}
            />
        ),
    };

    return (
        <CentralLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800">
                    New tenant
                </h2>
            }
        >
            <Head title="New tenant" />

            <div className="py-12">
                <div className="mx-auto max-w-3xl space-y-6 px-4 sm:px-6 lg:px-8">
                    <ol
                        aria-label="Tenant creation progress"
                        className="flex gap-x-6 overflow-x-auto bg-white px-4 py-4 shadow-sm sm:rounded-lg sm:px-6"
                    >
                        {steps.map((item, itemIndex) => (
                            <li
                                key={item.key}
                                className={
                                    'shrink-0 whitespace-nowrap text-sm ' +
                                    (item.key === step.key
                                        ? 'font-semibold text-gray-900'
                                        : 'text-gray-600')
                                }
                                aria-current={item.key === step.key ? 'step' : undefined}
                            >
                                {itemIndex + 1}. {item.label}
                            </li>
                        ))}
                    </ol>

                    <form
                        onSubmit={step.key === 'review' ? create : next}
                        className="space-y-6 bg-white p-4 shadow-sm sm:rounded-lg sm:p-6"
                    >
                        {panels[step.key]}

                        <div className="flex flex-wrap items-center gap-4">
                            {index > 0 && (
                                <SecondaryButton
                                    type="button"
                                    onClick={() => setStepKey(steps[index - 1].key)}
                                    disabled={validating || submitting}
                                >
                                    Back
                                </SecondaryButton>
                            )}

                            {step.key === 'review' ? (
                                <PrimaryButton disabled={submitting || admin.password === ''}>
                                    Create tenant
                                </PrimaryButton>
                            ) : (
                                <PrimaryButton disabled={validating}>
                                    Next
                                </PrimaryButton>
                            )}

                            {step.key === 'branding' && (
                                <SecondaryButton
                                    type="button"
                                    onClick={skipBranding}
                                    disabled={validating || submitting}
                                >
                                    Skip, use defaults
                                </SecondaryButton>
                            )}

                            <Link
                                href={route('central.tenants.index')}
                                className="text-sm text-gray-600 hover:text-gray-900"
                            >
                                Cancel
                            </Link>
                        </div>
                    </form>
                </div>
            </div>
        </CentralLayout>
    );
}

function Details({ name, id, onName, onId, nameError, idError }) {
    return (
        <div className="space-y-6">
            <div>
                <InputLabel htmlFor="name" value="Tenant name" />

                <TextInput
                    id="name"
                    value={name}
                    onChange={(event) => onName(event.target.value)}
                    className="mt-1 block w-full"
                    isFocused
                    required
                />

                <InputError message={nameError} className="mt-2" role="alert" />
            </div>

            <div>
                <InputLabel htmlFor="tenant-id" value="Tenant ID" />

                <TextInput
                    id="tenant-id"
                    value={id}
                    onChange={(event) => onId(event.target.value)}
                    className="mt-1 block w-full"
                    autoCapitalize="none"
                    autoCorrect="off"
                    spellCheck={false}
                    aria-describedby="tenant-id-help"
                    required
                />

                <p id="tenant-id-help" className="mt-1 text-sm text-gray-600">
                    {
                        "Used for the tenant's database (wl_<id>) and storage folder. It can't be changed after the tenant is created."
                    }
                </p>

                <InputError message={idError} className="mt-2" role="alert" />
            </div>
        </div>
    );
}

function Domains({
    domains,
    centralDomain,
    dnsTarget,
    errors,
    updateDomain,
    setPrimary,
    addDomain,
    removeDomain,
}) {
    return (
        <div className="space-y-6">
            <p className="text-sm text-gray-600">
                The primary domain is used for the login URL and all links.
            </p>

            {domains.map((row, index) => {
                const shown = hostname(row, centralDomain);

                return (
                    <div key={index} className="space-y-3 border-b border-gray-100 pb-6">
                        <div>
                            <InputLabel
                                htmlFor={`domain-type-${index}`}
                                value={`Domain ${index + 1}`}
                            />

                            <select
                                id={`domain-type-${index}`}
                                value={row.type}
                                onChange={(event) =>
                                    updateDomain(index, { type: event.target.value })
                                }
                                className="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                            >
                                <option value="subdomain">
                                    Subdomain of {centralDomain}
                                </option>
                                <option value="custom">Custom domain</option>
                            </select>
                        </div>

                        {row.type === 'subdomain' ? (
                            <div>
                                <InputLabel
                                    htmlFor={`domain-label-${index}`}
                                    value="Label"
                                />

                                <TextInput
                                    id={`domain-label-${index}`}
                                    value={row.label}
                                    onChange={(event) =>
                                        updateDomain(index, { label: event.target.value })
                                    }
                                    className="mt-1 block w-full"
                                    required
                                />

                                <InputError
                                    message={errors[`domains.${index}.label`]}
                                    className="mt-2"
                                    role="alert"
                                />
                            </div>
                        ) : (
                            <div>
                                <InputLabel
                                    htmlFor={`domain-host-${index}`}
                                    value="Hostname"
                                />

                                <TextInput
                                    id={`domain-host-${index}`}
                                    value={row.domain}
                                    placeholder="acme.example.com"
                                    onChange={(event) =>
                                        updateDomain(index, { domain: event.target.value })
                                    }
                                    className="mt-1 block w-full"
                                    required
                                />
                            </div>
                        )}

                        <p className="break-all text-sm text-gray-700">
                            {shown !== '' ? shown : 'The full hostname appears here.'}
                        </p>

                        {row.type === 'custom' && (
                            <CustomDomainDnsHint
                                domain={shown}
                                dnsTarget={dnsTarget}
                            />
                        )}

                        <InputError
                            message={errors[`domains.${index}.domain`]}
                            className="mt-2"
                            role="alert"
                        />

                        <label className="flex cursor-pointer items-center gap-2 text-sm text-gray-700">
                            <input
                                type="radio"
                                name="primary-domain"
                                checked={row.is_primary}
                                onChange={() => setPrimary(index)}
                            />
                            Primary
                        </label>

                        {domains.length > 1 && (
                            <SecondaryButton
                                type="button"
                                onClick={() => removeDomain(index)}
                            >
                                Remove
                            </SecondaryButton>
                        )}
                    </div>
                );
            })}

            <InputError message={errors.domains} className="mt-2" role="alert" />

            <SecondaryButton type="button" onClick={addDomain}>
                Add domain
            </SecondaryButton>
        </div>
    );
}

function Branding({ branding, setBranding, errors }) {
    function update(field, value) {
        setBranding({ ...branding, [field]: value });
    }

    return (
        <div className="space-y-6">
            <div>
                <InputLabel htmlFor="app-name" value="App name" />

                <TextInput
                    id="app-name"
                    value={branding.app_name}
                    onChange={(event) => update('app_name', event.target.value)}
                    className="mt-1 block w-full"
                    isFocused
                    required
                />

                <p className="mt-1 text-sm text-gray-500">
                    Shown in the tenant app. It starts as the tenant name.
                </p>

                <InputError message={errors['branding.app_name']} className="mt-2" role="alert" />
            </div>

            <ColourField
                id="primary-color"
                label="Primary colour"
                value={branding.primary_color}
                onChange={(value) => update('primary_color', value)}
                error={errors['branding.primary_color']}
            />

            <ColourField
                id="accent-color"
                label="Accent colour"
                value={branding.accent_color}
                onChange={(value) => update('accent_color', value)}
                error={errors['branding.accent_color']}
            />

            <div>
                <InputLabel htmlFor="support-email" value="Support email" />

                <TextInput
                    id="support-email"
                    type="email"
                    value={branding.support_email ?? ''}
                    onChange={(event) => update('support_email', event.target.value)}
                    className="mt-1 block w-full"
                />

                <InputError message={errors['branding.support_email']} className="mt-2" role="alert" />
            </div>
        </div>
    );
}

function ColourField({ id, label, value, onChange, error }) {
    const picker = /^#[0-9A-Fa-f]{6}$/.test(value) ? value : '#000000';

    return (
        <div>
            <InputLabel htmlFor={id} value={label} />

            <div className="mt-1 flex items-center gap-3">
                <input
                    id={`${id}-picker`}
                    type="color"
                    value={picker}
                    onChange={(event) => onChange(event.target.value.toUpperCase())}
                    aria-label={`${label} picker`}
                    className="h-10 w-14 cursor-pointer rounded border border-gray-300 bg-white p-1"
                />

                <TextInput
                    id={id}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    className="block w-full"
                    required
                />
            </div>

            <InputError message={error} className="mt-2" role="alert" />
        </div>
    );
}

function Admin({ admin, setAdmin, errors }) {
    function update(field, value) {
        setAdmin({ ...admin, [field]: value });
    }

    return (
        <div className="space-y-6">
            <div>
                <InputLabel htmlFor="admin-name" value="Name" />

                <TextInput
                    id="admin-name"
                    value={admin.name}
                    onChange={(event) => update('name', event.target.value)}
                    className="mt-1 block w-full"
                    isFocused
                    required
                />

                <InputError message={errors['admin.name']} className="mt-2" role="alert" />
            </div>

            <div>
                <InputLabel htmlFor="admin-email" value="Email" />

                <TextInput
                    id="admin-email"
                    type="email"
                    value={admin.email}
                    onChange={(event) => update('email', event.target.value)}
                    className="mt-1 block w-full"
                    required
                />

                <InputError message={errors['admin.email']} className="mt-2" role="alert" />
            </div>

            <div>
                <InputLabel htmlFor="admin-password" value="Password" />

                <TextInput
                    id="admin-password"
                    type="password"
                    value={admin.password}
                    onChange={(event) => update('password', event.target.value)}
                    className="mt-1 block w-full"
                    autoComplete="new-password"
                    required
                />

                <InputError message={errors['admin.password']} className="mt-2" role="alert" />
            </div>

            <div>
                <InputLabel
                    htmlFor="admin-password-confirmation"
                    value="Confirm password"
                />

                <TextInput
                    id="admin-password-confirmation"
                    type="password"
                    value={admin.password_confirmation}
                    onChange={(event) =>
                        update('password_confirmation', event.target.value)
                    }
                    className="mt-1 block w-full"
                    autoComplete="new-password"
                    required
                />
            </div>
        </div>
    );
}

function Review({ name, id, domains, branding, brandingSkipped, admin, centralDomain, passwordMissing, onEdit }) {
    return (
        <div className="space-y-4 text-sm text-gray-800">
            <ReviewSection title="Details" onEdit={() => onEdit('details')}>
                <p>{name}</p>
                <p className="break-all">{id}</p>
            </ReviewSection>

            <ReviewSection title="Domains" onEdit={() => onEdit('domains')}>
                <ul className="space-y-1">
                    {domains.map((row, index) => (
                        <li key={index} className="break-all">
                            {row.is_primary && (
                                <span title="Primary" aria-label="Primary domain">
                                    ★{' '}
                                </span>
                            )}
                            {hostname(row, centralDomain)}
                        </li>
                    ))}
                </ul>
            </ReviewSection>

            <ReviewSection title="First admin" onEdit={() => onEdit('admin')}>
                <p>{admin.name}</p>
                <p className="break-all">{admin.email}</p>
            </ReviewSection>

            {passwordMissing && (
                <div className="rounded-md bg-yellow-50 p-4 text-yellow-800" role="status">
                    <p>The password was not kept. Enter it again before creating the tenant.</p>
                    <button
                        type="button"
                        onClick={() => onEdit('admin')}
                        className="mt-2 cursor-pointer text-sm font-medium text-yellow-900 underline transition-colors duration-200 hover:text-yellow-950"
                    >
                        Enter password
                    </button>
                </div>
            )}

            <ReviewSection title="Branding" onEdit={() => onEdit('branding')}>
                {brandingSkipped ? (
                    <p>Defaults (can be edited later)</p>
                ) : (
                    <>
                        <p>{branding.app_name}</p>
                        <p className="mt-1 flex items-center gap-2">
                            <span
                                className="inline-block h-4 w-4 rounded border border-gray-300"
                                style={{ backgroundColor: branding.primary_color }}
                            />
                            Primary {branding.primary_color}
                        </p>
                        <p className="mt-1 flex items-center gap-2">
                            <span
                                className="inline-block h-4 w-4 rounded border border-gray-300"
                                style={{ backgroundColor: branding.accent_color }}
                            />
                            Accent {branding.accent_color}
                        </p>
                        <p className="break-all">{branding.support_email || 'No support email'}</p>
                    </>
                )}
            </ReviewSection>
        </div>
    );
}

function ReviewSection({ title, onEdit, children }) {
    return (
        <section className="space-y-1 border-b border-gray-100 pb-4">
            <div className="flex items-center justify-between gap-3">
                <h3 className="font-medium text-gray-500">{title}</h3>
                <button
                    type="button"
                    onClick={onEdit}
                    className="cursor-pointer text-sm font-medium text-indigo-600 transition-colors duration-200 hover:text-indigo-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2"
                >
                    Edit
                </button>
            </div>
            {children}
        </section>
    );
}
