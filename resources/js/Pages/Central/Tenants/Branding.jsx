import ConfirmDialog from '@/Components/ConfirmDialog';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PageHeader from '@/Components/PageHeader';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import CentralLayout from '@/Layouts/CentralLayout';
import { contrastText } from '@/lib/contrast';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

const iconPaths = {
    home: 'M2.25 12 11.204 3.045a1.125 1.125 0 0 1 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75',
    users: 'M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z',
    'book-open': 'M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25',
    'life-buoy': 'M16.712 4.33a9.027 9.027 0 0 1 0 15.34m-9.424 0a9.027 9.027 0 0 1 0-15.34m9.424 2.378a3 3 0 0 1 0 10.584m-9.424 0a3 3 0 0 1 0-10.584M12 12h.008v.008H12V12Z',
    link: 'M13.19 8.688a4.5 4.5 0 0 1 1.242 7.244l-4.5 4.5a4.5 4.5 0 0 1-6.364-6.364l1.757-1.757m13.35-.622 1.757-1.757a4.5 4.5 0 0 0-6.364-6.364l-4.5 4.5a4.5 4.5 0 0 0 1.242 7.244',
    mail: 'M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75',
    settings: 'M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
    'bar-chart': 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z',
    'file-text': 'M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z',
    'help-circle': 'M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 5.25h.008v.008H12v-.008Z',
    shield: 'M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z',
    'credit-card': 'M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z',
};

function ruleText(asset) {
    const extensions = asset.extensions.map((extension) => extension.toUpperCase()).join(', ');
    const size = asset.max_kilobytes >= 1024
        ? `${asset.max_kilobytes / 1024} MB`
        : `${asset.max_kilobytes} KB`;

    return `${extensions}. Maximum ${size}. SVG is not allowed.`;
}

function BrandIcon({ name, className = 'h-4 w-4' }) {
    const path = iconPaths[name];

    if (!path) {
        return null;
    }

    return (
        <svg
            viewBox="0 0 24 24"
            className={className}
            fill="none"
            stroke="currentColor"
            strokeWidth="1.5"
            aria-hidden="true"
        >
            <path strokeLinecap="round" strokeLinejoin="round" d={path} />
        </svg>
    );
}

export default function Branding({ tenant, branding, links, limits, icons, assets }) {
    const identity = useForm({
        app_name: branding.app_name,
        support_email: branding.support_email ?? '',
        primary_color: branding.primary_color,
        accent_color: branding.accent_color,
    });
    const [logoPreview, setLogoPreview] = useState(branding.logo_url);
    const [faviconPreview, setFaviconPreview] = useState(branding.favicon_url);
    const sidebarDraft = useForm({
        type: 'sidebar',
        label: '',
        url: '',
        icon: 'link',
    });
    const footerDraft = useForm({
        type: 'footer',
        label: '',
        url: '',
    });

    const textColor = contrastText(identity.data.primary_color);
    const sidebarFull = links.sidebar.length >= limits.sidebar;
    const footerFull = links.footer.length >= limits.footer;
    const previewLinks = [
        ...links.sidebar,
        ...(sidebarDraft.data.label.trim() !== ''
            ? [{
                id: 'draft',
                label: sidebarDraft.data.label,
                url: sidebarDraft.data.url,
                icon: sidebarDraft.data.icon,
            }]
            : []),
    ];

    function saveIdentity(event) {
        event.preventDefault();

        identity.put(route('central.tenants.branding.update', tenant.id), {
            preserveScroll: true,
        });
    }

    function addLink(form) {
        form.post(route('central.tenants.branding.links.store', tenant.id), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    return (
        <CentralLayout>
            <Head title={`${tenant.name} branding`} />

            <div className="ui-page">
                <PageHeader title={`${tenant.name} branding`} description="Name, colours, logo and links." />
                <div className="grid gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
                        <nav className="flex gap-6 border-b border-gray-200">
                            <Link
                                href={route('central.tenants.show', tenant.id)}
                                className="px-1 pb-3 text-sm font-medium text-gray-500 hover:text-gray-800"
                            >
                                Overview
                            </Link>
                            <span className="border-b-2 border-indigo-500 px-1 pb-3 text-sm font-medium text-gray-900">
                                Branding
                            </span>
                        </nav>

                        <div className="space-y-8 bg-white p-6 shadow-sm sm:rounded-lg">
                            <section className="space-y-4">
                                <h3 className="text-base font-semibold text-gray-900">Identity</h3>

                                <form onSubmit={saveIdentity} className="space-y-4">
                                    <div>
                                        <InputLabel htmlFor="app-name" value="App name" />
                                        <TextInput
                                            id="app-name"
                                            value={identity.data.app_name}
                                            onChange={(event) => identity.setData('app_name', event.target.value)}
                                            className="mt-1 block w-full"
                                        />
                                        <InputError message={identity.errors.app_name} className="mt-2" />
                                    </div>

                                    <div>
                                        <InputLabel htmlFor="support-email" value="Support email" />
                                        <TextInput
                                            id="support-email"
                                            type="email"
                                            value={identity.data.support_email}
                                            onChange={(event) => identity.setData('support_email', event.target.value)}
                                            className="mt-1 block w-full"
                                        />
                                        <InputError message={identity.errors.support_email} className="mt-2" />
                                    </div>
                                </form>

                                <AssetField
                                    kind="logo"
                                    tenantId={tenant.id}
                                    label="Logo"
                                    rules={ruleText(assets.logo)}
                                    hasFile={branding.has_logo}
                                    preview={logoPreview}
                                    onPreview={setLogoPreview}
                                />

                                <AssetField
                                    kind="favicon"
                                    tenantId={tenant.id}
                                    label="Favicon"
                                    rules={ruleText(assets.favicon)}
                                    hasFile={branding.has_favicon}
                                    preview={faviconPreview}
                                    onPreview={setFaviconPreview}
                                />
                            </section>

                            <form onSubmit={saveIdentity} className="space-y-4">
                            <section className="space-y-4">
                                <h3 className="text-base font-semibold text-gray-900">Colours</h3>

                                <ColourField
                                    id="primary-color"
                                    label="Primary colour"
                                    value={identity.data.primary_color}
                                    error={identity.errors.primary_color}
                                    onChange={(value) => identity.setData('primary_color', value)}
                                />

                                <div
                                    className="inline-flex rounded-md px-3 py-2 text-sm font-medium"
                                    style={{
                                        backgroundColor: /^#[0-9A-Fa-f]{6}$/.test(identity.data.primary_color)
                                            ? identity.data.primary_color
                                            : '#111827',
                                        color: textColor === 'black' ? '#111827' : '#ffffff',
                                    }}
                                >
                                    {textColor === 'black' ? 'Black' : 'White'} text on primary
                                </div>

                                <ColourField
                                    id="accent-color"
                                    label="Accent colour"
                                    value={identity.data.accent_color}
                                    error={identity.errors.accent_color}
                                    onChange={(value) => identity.setData('accent_color', value)}
                                />
                            </section>

                            <PrimaryButton processing={identity.processing}>
                                Save branding
                            </PrimaryButton>
                            </form>
                        </div>

                        <LinkSection
                            title="Sidebar links"
                            type="sidebar"
                            links={links.sidebar}
                            limit={limits.sidebar}
                            full={sidebarFull}
                            icons={icons}
                            tenantId={tenant.id}
                            form={sidebarDraft}
                            onAdd={(event) => {
                                event.preventDefault();
                                addLink(sidebarDraft);
                            }}
                        />

                        <LinkSection
                            title="Footer links"
                            type="footer"
                            links={links.footer}
                            limit={limits.footer}
                            full={footerFull}
                            icons={[]}
                            tenantId={tenant.id}
                            form={footerDraft}
                            onAdd={(event) => {
                                event.preventDefault();
                                addLink(footerDraft);
                            }}
                        />
                    </div>

                    <Preview
                        appName={identity.data.app_name}
                        logo={logoPreview}
                        primary={identity.data.primary_color}
                        accent={identity.data.accent_color}
                        textColor={textColor}
                        links={previewLinks}
                        supportEmail={identity.data.support_email}
                    />
                </div>
            </div>
        </CentralLayout>
    );
}

function ColourField({ id, label, value, onChange, error }) {
    const picker = /^#[0-9A-Fa-f]{6}$/.test(value) ? value : '#000000';

    return (
        <div>
            <InputLabel htmlFor={id} value={label} />
            <div className="mt-1 flex items-center gap-3">
                <input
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
                />
            </div>
            <InputError message={error} className="mt-2" />
        </div>
    );
}

function AssetField({ kind, tenantId, label, rules, hasFile, preview, onPreview }) {
    const form = useForm({ file: null });
    const remove = useForm({});
    const [confirming, setConfirming] = useState(false);

    function upload(event) {
        event.preventDefault();

        form.post(route('central.tenants.branding.assets.store', [tenantId, kind]), {
            forceFormData: true,
            preserveScroll: true,
        });
    }

    return (
        <div>
            <InputLabel htmlFor={`${kind}-file`} value={label} />
            <p className="mt-1 text-sm text-gray-500">{rules}</p>

            {preview && (
                <img
                    src={preview}
                    alt=""
                    className="mt-3 h-12 w-12 rounded border border-gray-200 object-contain"
                />
            )}

            <form onSubmit={upload} className="mt-3 flex flex-wrap items-center gap-3">
                <input
                    id={`${kind}-file`}
                    type="file"
                    onChange={(event) => {
                        const file = event.target.files?.[0] ?? null;

                        form.setData('file', file);
                        onPreview(file ? URL.createObjectURL(file) : preview);
                    }}
                    className="block text-sm text-gray-700"
                />
                <SecondaryButton processing={form.processing} disabled={!form.data.file}>
                    Upload
                </SecondaryButton>
                {hasFile && (
                    <button
                        type="button"
                        onClick={() => setConfirming(true)}
                        className="inline-flex min-h-11 cursor-pointer items-center text-sm font-medium text-danger hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-danger"
                    >
                        Remove
                    </button>
                )}
            </form>
            <InputError message={form.errors.file} className="mt-2" />
            <ConfirmDialog
                open={confirming}
                title={`Remove the ${label.toLowerCase()}?`}
                message="The file is deleted. You can upload another one."
                confirmLabel="Remove"
                tone="danger"
                processing={remove.processing}
                onClose={() => setConfirming(false)}
                onConfirm={() => {
                    remove.delete(route('central.tenants.branding.assets.destroy', [tenantId, kind]), {
                        preserveScroll: true,
                        onFinish: () => setConfirming(false),
                    });
                }}
            />
        </div>
    );
}

function LinkSection({ title, type, links, limit, full, icons, tenantId, form, onAdd }) {
    return (
        <section className="bg-white p-6 shadow-sm sm:rounded-lg">
            <div className="flex items-baseline justify-between gap-4">
                <h3 className="text-base font-semibold text-gray-900">{title}</h3>
                <p className="text-sm text-gray-500">
                    {links.length} of {limit}
                </p>
            </div>

            <ul className="mt-4 divide-y divide-gray-200">
                {links.map((link, index) => (
                    <LinkRow
                        key={link.id}
                        link={link}
                        type={type}
                        tenantId={tenantId}
                        icons={icons}
                        isFirst={index === 0}
                        isLast={index === links.length - 1}
                    />
                ))}
            </ul>

            {full ? (
                <p className="mt-4 text-sm text-gray-600">
                    This tenant already has {limit} {type} links.
                </p>
            ) : (
                <form onSubmit={onAdd} className="mt-4 space-y-3 border-t border-gray-200 pt-4">
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div>
                            <InputLabel htmlFor={`${type}-label`} value="Label" />
                            <TextInput
                                id={`${type}-label`}
                                value={form.data.label}
                                onChange={(event) => form.setData('label', event.target.value)}
                                className="mt-1 block w-full"
                            />
                            <InputError message={form.errors.label} className="mt-2" />
                        </div>
                        <div>
                            <InputLabel htmlFor={`${type}-url`} value="URL" />
                            <TextInput
                                id={`${type}-url`}
                                value={form.data.url}
                                onChange={(event) => form.setData('url', event.target.value)}
                                className="mt-1 block w-full"
                            />
                            <InputError message={form.errors.url} className="mt-2" />
                        </div>
                    </div>

                    {type === 'sidebar' && (
                        <IconSelect
                            id={`${type}-icon`}
                            icons={icons}
                            value={form.data.icon}
                            onChange={(value) => form.setData('icon', value)}
                            error={form.errors.icon}
                        />
                    )}

                    <PrimaryButton processing={form.processing}>Add link</PrimaryButton>
                </form>
            )}
        </section>
    );
}

function LinkRow({ link, type, tenantId, icons, isFirst, isLast }) {
    const [editing, setEditing] = useState(false);
    const [confirming, setConfirming] = useState(false);
    const form = useForm({
        type,
        label: link.label,
        url: link.url,
        icon: link.icon ?? '',
    });
    const remove = useForm({});

    function save(event) {
        event.preventDefault();

        form.put(route('central.tenants.branding.links.update', [tenantId, link.id]), {
            preserveScroll: true,
            onSuccess: () => setEditing(false),
        });
    }

    function move(direction) {
        router.post(
            route('central.tenants.branding.links.move', [tenantId, link.id]),
            { direction },
            { preserveScroll: true },
        );
    }

    return (
        <li className="py-3">
            {editing ? (
                <form onSubmit={save} className="space-y-3">
                    <div className="grid gap-3 sm:grid-cols-2">
                        <TextInput
                            value={form.data.label}
                            onChange={(event) => form.setData('label', event.target.value)}
                            className="block w-full"
                            aria-label="Label"
                        />
                        <TextInput
                            value={form.data.url}
                            onChange={(event) => form.setData('url', event.target.value)}
                            className="block w-full"
                            aria-label="URL"
                        />
                    </div>
                    {type === 'sidebar' && (
                        <IconSelect
                            id={`edit-icon-${link.id}`}
                            icons={icons}
                            value={form.data.icon}
                            onChange={(value) => form.setData('icon', value)}
                            error={form.errors.icon}
                        />
                    )}
                    <InputError message={form.errors.label || form.errors.url} className="mt-2" />
                    <div className="flex gap-3">
                        <PrimaryButton processing={form.processing}>Save</PrimaryButton>
                        <SecondaryButton type="button" onClick={() => setEditing(false)}>
                            Cancel
                        </SecondaryButton>
                    </div>
                </form>
            ) : (
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="min-w-0">
                        <p className="flex items-center gap-2 text-sm font-medium text-gray-900">
                            {type === 'sidebar' && link.icon && <BrandIcon name={link.icon} />}
                            {link.label}
                        </p>
                        <p className="truncate text-sm text-gray-500">{link.url}</p>
                    </div>
                    <div className="flex items-center gap-3 text-sm">
                        <button type="button" onClick={() => move('up')} disabled={isFirst} className="text-gray-600 disabled:text-gray-300">
                            Up
                        </button>
                        <button type="button" onClick={() => move('down')} disabled={isLast} className="text-gray-600 disabled:text-gray-300">
                            Down
                        </button>
                        <button type="button" onClick={() => setEditing(true)} className="text-indigo-600 hover:text-indigo-800">
                            Edit
                        </button>
                        <button
                            type="button"
                            onClick={() => setConfirming(true)}
                            className="inline-flex min-h-11 cursor-pointer items-center text-sm font-medium text-danger hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-danger"
                        >
                            Delete
                        </button>
                    </div>
                </div>
            )}
            <ConfirmDialog
                open={confirming}
                title={`Delete ${link.label}?`}
                message="This removes the link from the workspace."
                confirmLabel="Delete"
                tone="danger"
                processing={remove.processing}
                onClose={() => setConfirming(false)}
                onConfirm={() => {
                    remove.delete(route('central.tenants.branding.links.destroy', [tenantId, link.id]), {
                        preserveScroll: true,
                        onFinish: () => setConfirming(false),
                    });
                }}
            />
        </li>
    );
}

function IconSelect({ id, icons, value, onChange, error }) {
    return (
        <div>
            <InputLabel htmlFor={id} value="Icon" />
            <div className="mt-1 flex items-center gap-3">
                <BrandIcon name={value} className="h-5 w-5 text-gray-700" />
                <select
                    id={id}
                    value={value ?? ''}
                    onChange={(event) => onChange(event.target.value)}
                    className="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
                    <option value="">No icon</option>
                    {icons.map((icon) => (
                        <option key={icon} value={icon}>
                            {icon}
                        </option>
                    ))}
                </select>
            </div>
            <InputError message={error} className="mt-2" />
        </div>
    );
}

function Preview({ appName, logo, primary, accent, textColor, links, supportEmail }) {
    const readable = /^#[0-9A-Fa-f]{6}$/.test(primary) ? primary : '#4F46E5';
    const accentColour = /^#[0-9A-Fa-f]{6}$/.test(accent) ? accent : '#F59E0B';

    return (
        <aside className="h-fit bg-white p-6 shadow-sm sm:rounded-lg">
            <h3 className="text-base font-semibold text-gray-900">Preview</h3>
            <p className="mt-1 text-sm text-gray-500">Uses the values in the form, including ones not saved yet.</p>

            <div className="mt-4 overflow-hidden rounded-lg border border-gray-200">
                <div className="bg-gray-900 p-4 text-white">
                    <div className="flex items-center gap-2 text-sm font-semibold">
                        {logo && <img src={logo} alt="" className="h-6 w-6 rounded object-contain" />}
                        <span>{appName || 'App name'}</span>
                    </div>
                    <ul className="mt-4 space-y-2 text-sm text-gray-200">
                        {links.length === 0 && <li className="text-gray-400">No sidebar links</li>}
                        {links.map((link) => (
                            <li key={link.id} className="flex items-center gap-2">
                                {link.icon && <BrandIcon name={link.icon} />}
                                {link.label}
                            </li>
                        ))}
                    </ul>
                </div>
                <div className="space-y-3 p-4">
                    <button
                        type="button"
                        className="rounded-md px-3 py-2 text-sm font-medium"
                        style={{
                            backgroundColor: readable,
                            color: textColor === 'black' ? '#111827' : '#ffffff',
                        }}
                    >
                        Primary button
                    </button>
                    <p className="text-sm" style={{ color: accentColour }}>
                        {supportEmail || 'Accent text'}
                    </p>
                </div>
            </div>
        </aside>
    );
}
