/**
 * Skeleton rows for a table, and cards for a phone, while a list request is in flight.
 */
export default function ListLoading({ count = 5 }) {
    const rows = Array.from({ length: count }, (_, index) => index);

    return (
        <div aria-busy="true" aria-live="polite">
            <span className="sr-only">Loading</span>
            <div className="hidden md:block">
                {rows.map((row) => (
                    <div
                        key={row}
                        className="h-14 animate-pulse border-b border-border bg-surface-muted motion-reduce:animate-none"
                    />
                ))}
            </div>
            <div className="space-y-3 p-3 md:hidden">
                {rows.map((row) => (
                    <div
                        key={row}
                        className="h-28 animate-pulse rounded-lg border border-border bg-surface-muted motion-reduce:animate-none"
                    />
                ))}
            </div>
        </div>
    );
}
