import { Link } from '@inertiajs/react';
import { Inbox } from 'lucide-react';

/**
 * Shown when a list has no rows. action is a link or a button.
 */
export default function EmptyState({
    icon: Icon = Inbox,
    title,
    message,
    action,
}) {
    return (
        <div className="px-6 py-12 text-center">
            <Icon className="mx-auto h-8 w-8 text-muted" aria-hidden="true" />
            <h3 className="mt-3 text-base font-semibold text-text">{title}</h3>
            {message && <p className="mt-1 text-sm text-muted">{message}</p>}
            {action && (
                <div className="mt-4">
                    {action.href ? (
                        <Link
                            href={action.href}
                            className={
                                'inline-flex min-h-11 cursor-pointer items-center justify-center rounded-md px-4 text-sm font-semibold transition-colors duration-200 hover:opacity-90 focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 ' +
                                (action.brand
                                    ? 'bg-brand text-brand-contrast focus-visible:ring-brand'
                                    : 'bg-primary text-white focus-visible:ring-focus')
                            }
                        >
                            {action.label}
                        </Link>
                    ) : (
                        <button
                            type="button"
                            onClick={action.onClick}
                            className="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-md border border-border bg-surface px-4 text-sm font-semibold text-text shadow-sm transition-colors duration-200 hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2"
                        >
                            {action.label}
                        </button>
                    )}
                </div>
            )}
        </div>
    );
}
