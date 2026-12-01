import { Link } from '@inertiajs/react';

export default function NavLink({
    active = false,
    className = '',
    children,
    ...props
}) {
    return (
        <Link
            {...props}
            className={
                'inline-flex min-h-11 cursor-pointer items-center border-b-2 px-1 pt-1 text-sm font-medium leading-5 transition-colors duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:ring-offset-2 ' +
                (active
                    ? 'border-primary text-text'
                    : 'border-transparent text-muted hover:border-border hover:text-text') +
                className
            }
        >
            {children}
        </Link>
    );
}
