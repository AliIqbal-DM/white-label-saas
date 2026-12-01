import Spinner from '@/Components/Spinner';

/**
 * Main action. Pass brand on tenant pages so the button uses the tenant colour.
 * processing disables the button and shows a spinner.
 */
export default function PrimaryButton({
    className = '',
    disabled,
    processing = false,
    children,
    brand = false,
    ...props
}) {
    const busy = Boolean(disabled || processing);
    const color = brand
        ? 'bg-brand text-brand-contrast hover:opacity-90 focus-visible:ring-brand'
        : 'bg-primary text-white hover:opacity-90 focus-visible:ring-focus';

    return (
        <button
            {...props}
            className={
                `inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-md px-4 py-2 text-sm font-semibold transition-colors duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 ${color} ` +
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
