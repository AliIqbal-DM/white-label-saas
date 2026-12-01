import PageHeader from '@/Components/PageHeader';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, usePage } from '@inertiajs/react';

export default function Settings({ workspace }) {
    const { branding } = usePage().props;
    const domains = workspace?.domains ?? [];

    return (
        <AdminLayout>
            <Head title="Settings" />
            <div className="ui-page max-w-3xl">
                    <PageHeader
                        title="Workspace"
                        description="Branding and domains are managed by your platform provider."
                    />

                    <section className="rounded-lg bg-white p-6 shadow-sm">
                        <h2 className="text-base font-semibold text-slate-900">Details</h2>
                        <dl className="mt-4 space-y-4">
                            <div>
                                <dt className="text-sm font-medium text-slate-600">Name</dt>
                                <dd className="mt-1 text-sm text-slate-900">{workspace.name}</dd>
                            </div>
                            <div>
                                <dt className="text-sm font-medium text-slate-600">Domains</dt>
                                <dd className="mt-2 space-y-2">
                                    {domains.map((domain) => (
                                        <div key={domain.domain} className="flex flex-wrap items-center gap-2">
                                            <span className="text-sm text-slate-900">{domain.domain}</span>
                                            {domain.is_primary && (
                                                <span className="inline-flex rounded-full bg-brand px-2 py-0.5 text-xs font-medium text-brand-contrast">
                                                    Primary
                                                </span>
                                            )}
                                        </div>
                                    ))}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-sm font-medium text-slate-600">Owner</dt>
                                <dd className="mt-1 text-sm text-slate-900">
                                    {workspace.owner
                                        ? `${workspace.owner.name} · ${workspace.owner.email}`
                                        : 'No owner is set.'}
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <section className="rounded-lg bg-white p-6 shadow-sm">
                        <h2 className="text-base font-semibold text-slate-900">Branding</h2>
                        <div className="mt-4 flex flex-col gap-4 sm:flex-row sm:items-center">
                            {branding?.logo_url ? (
                                <img
                                    src={branding.logo_url}
                                    alt={branding.app_name}
                                    className="h-12 w-auto max-w-[12rem] object-contain"
                                />
                            ) : (
                                <p className="text-lg font-semibold text-brand">{branding?.app_name}</p>
                            )}
                            <div>
                                <p className="text-sm font-medium text-slate-900">{branding?.app_name}</p>
                                <div className="mt-2 flex flex-wrap gap-3">
                                    <ColorSwatch label="Primary" color={branding?.primary_color} />
                                    <ColorSwatch label="Accent" color={branding?.accent_color} />
                                </div>
                            </div>
                        </div>
                    </section>
            </div>
        </AdminLayout>
    );
}

function ColorSwatch({ label, color }) {
    return (
        <div className="flex items-center gap-2">
            <span
                className="h-6 w-6 rounded border border-slate-200"
                style={{ backgroundColor: color }}
                aria-hidden="true"
            />
            <span className="text-xs text-slate-700">
                {label}
                {color ? ` ${color}` : ''}
            </span>
        </div>
    );
}
