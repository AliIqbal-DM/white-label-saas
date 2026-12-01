import Spinner from '@/Components/Spinner';
import { forwardRef } from 'react';

/**
 * Quiet action. The ref is used so a dialog can focus Cancel first.
 */
const SecondaryButton = forwardRef(function SecondaryButton(
    { type = 'button', className = '', disabled, processing = false, children, ...props },
    ref,
) {
    const busy = Boolean(disabled || processing);

    return (
        <button
            {...props}
            ref={ref}
            type={type}
            className={
                `inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-md border border-border bg-surface px-4 py-2 text-sm font-semibold text-text shadow-sm transition-colors duration-200 hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 ` +
                className
            }
            disabled={busy}
            aria-busy={processing ? 'true' : undefined}
        >
            {processing && <Spinner />}
            {children}
        </button>
    );
});

export default SecondaryButton;
