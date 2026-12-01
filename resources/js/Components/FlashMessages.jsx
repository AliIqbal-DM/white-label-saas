/**
 * Flash messages for every layout. The region is announced when it updates.
 */
export default function FlashMessages({ flash, className = '' }) {
    if (!flash?.success && !flash?.error) {
        return null;
    }

    return (
        <div
            className={
                className ||
                'mx-auto w-full min-w-0 max-w-7xl space-y-3 px-4 pt-6 sm:px-6 lg:px-8'
            }
            aria-live="polite"
        >
            {flash.success && (
                <div role="status" className="rounded-md bg-success-surface p-4 text-sm text-success-foreground">
                    {flash.success}
                </div>
            )}
            {flash.error && (
                <div role="alert" className="rounded-md bg-danger-surface p-4 text-sm text-danger-foreground">
                    {flash.error}
                </div>
            )}
        </div>
    );
}
