import { Link } from '@inertiajs/react';

/**
 * Laravel paginator links. Hidden when there is only one page.
 */
export default function Pagination({ links, brand = false }) {
    if (!links || links.length <= 3) {
        return null;
    }

    const active = brand ? 'bg-brand text-brand-contrast' : 'bg-primary text-white';

    return (
        <nav className="flex flex-wrap gap-1 border-t border-border px-4 py-3" aria-label="Pagination">
            {links.map((link, index) =>
                link.url ? (
                    <Link
                        key={`${link.label}-${index}`}
                        href={link.url}
                        preserveScroll
                        preserveState
                        className={
                            'inline-flex min-h-11 cursor-pointer items-center rounded-md px-3 text-sm transition-colors duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-focus ' +
                            (link.active ? active : 'text-text hover:bg-surface-muted')
                        }
                        dangerouslySetInnerHTML={{ __html: link.label }}
                    />
                ) : (
                    <span
                        key={`${link.label}-${index}`}
                        className="inline-flex min-h-11 items-center rounded-md px-3 text-sm text-muted"
                        dangerouslySetInnerHTML={{ __html: link.label }}
                    />
                ),
            )}
        </nav>
    );
}
