import { Link } from '@inertiajs/react';

export default function ResponsiveNavLink({
    active = false,
    className = '',
    children,
    ...props
}) {
    return (
        <Link
            {...props}
            className={`flex min-h-11 w-full cursor-pointer items-center border-l-4 py-2 pe-4 ps-3 ${
                active
                    ? 'border-primary bg-surface-muted text-text'
                    : 'border-transparent text-muted hover:border-border hover:bg-surface-muted hover:text-text'
            } text-base font-medium transition-colors duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-focus ${className}`}
        >
            {children}
        </Link>
    );
}
