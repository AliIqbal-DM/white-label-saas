import EmptyState from '@/Components/EmptyState';
import ErrorState from '@/Components/ErrorState';
import ListLoading from '@/Components/ListLoading';

/**
 * Picks the loading, error, empty or ready view for a list.
 */
export default function ListRegion({
    status,
    onRetry,
    emptyTitle,
    emptyMessage,
    emptyAction,
    count = 5,
    brand = false,
    children,
}) {
    if (status === 'loading') {
        return <ListLoading count={count} />;
    }

    if (status === 'error') {
        return <ErrorState onRetry={onRetry} brand={brand} />;
    }

    if (status === 'empty') {
        return <EmptyState title={emptyTitle} message={emptyMessage} action={emptyAction} />;
    }

    return children;
}
