/**
 * One badge for every status in the app.
 * Tenant, import, role and owner states share these colours.
 */
const tones = {
    active: 'bg-success-surface text-success-foreground',
    completed: 'bg-success-surface text-success-foreground',
    suspended: 'bg-warning-surface text-warning-foreground',
    processing: 'bg-warning-surface text-warning-foreground',
    open: 'bg-warning-surface text-warning-foreground',
    owner: 'bg-warning-surface text-warning-foreground',
    provisioning: 'bg-info-surface text-info-foreground',
    failed: 'bg-danger-surface text-danger-foreground',
    pending: 'bg-surface-muted text-muted',
    ended: 'bg-surface-muted text-text',
    user: 'bg-surface-muted text-text',
    admin: 'bg-brand text-brand-contrast',
    shared: 'bg-brand text-brand-contrast',
    primary: 'bg-brand text-brand-contrast',
};

const labels = {
    active: 'Active',
    suspended: 'Suspended',
    provisioning: 'Provisioning',
    failed: 'Failed',
    pending: 'Pending',
    processing: 'Processing',
    completed: 'Completed',
    open: 'Open',
    ended: 'Ended',
    admin: 'Admin',
    user: 'User',
    owner: 'Owner',
    shared: 'Shared',
    primary: 'Primary',
};

export default function StatusBadge({ status, tone, label, detail }) {
    const key = tone || status || 'user';
    const text = label ?? labels[status] ?? status;

    return (
        <span
            className={
                'inline-flex max-w-full items-center gap-2 rounded-full px-2.5 py-0.5 text-xs font-medium ' +
                (tones[key] ?? tones.user)
            }
        >
            <span className="truncate">{text}</span>
            {detail && <span className="font-normal">{detail}</span>}
        </span>
    );
}
