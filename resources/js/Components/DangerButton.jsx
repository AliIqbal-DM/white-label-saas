import Spinner from '@/Components/Spinner';

/**
 * Destructive action. processing disables the button and shows a spinner.
 */
export default function DangerButton({
    className = '',
    disabled,
    processing = false,
    children,
    ...props
}) {
    const busy = Boolean(disabled || processing);

    return (
        <button
            {...props}
            className={
                `inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-md bg-danger px-4 py-2 text-sm font-semibold text-white transition-colors duration-200 hover:opacity-90 focus:outline-none focus-visible:ring-2 focus-visible:ring-danger focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 ` +
                className
            }
            disabled={busy}
            aria-busy={processing ? 'true' : undefined}
        >
            {processing && <Spinner />}
            {children}
        </button>
    );
}
