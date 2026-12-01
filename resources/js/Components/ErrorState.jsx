import { AlertTriangle } from 'lucide-react';

/**
 * Shown when a list request fails. Retry calls the function it is given.
 */
export default function ErrorState({
    title = 'Could not load this list',
    message = 'The request failed. Try again.',
    onRetry,
    brand = false,
}) {
    return (
        <div role="alert" className="px-6 py-12 text-center">
            <AlertTriangle className="mx-auto h-8 w-8 text-danger" aria-hidden="true" />
            <h3 className="mt-3 text-base font-semibold text-text">{title}</h3>
            <p className="mt-1 text-sm text-muted">{message}</p>
            <button
                type="button"
                onClick={onRetry}
                className={
                    'mt-4 inline-flex min-h-11 cursor-pointer items-center justify-center rounded-md px-4 text-sm font-semibold transition-colors duration-200 hover:opacity-90 focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 ' +
                    (brand
                        ? 'bg-brand text-brand-contrast focus-visible:ring-brand'
                        : 'bg-primary text-white focus-visible:ring-focus')
                }
            >
                Retry
            </button>
        </div>
    );
}
