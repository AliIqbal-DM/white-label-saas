import ApplicationLogo from '@/Components/ApplicationLogo';
import FlashMessages from '@/Components/FlashMessages';
import { Link, usePage } from '@inertiajs/react';

export default function GuestLayout({ children }) {
    const { flash } = usePage().props;

    return (
        <div className="flex min-h-screen flex-col items-center overflow-x-clip bg-surface-muted px-4 pt-6 sm:justify-center sm:pt-0">
            <Link href="/" className="rounded-md focus:outline-none focus-visible:ring-2 focus-visible:ring-focus" aria-label="Home">
                <ApplicationLogo className="h-20 w-20 fill-current text-muted" />
            </Link>

            <FlashMessages flash={flash} className="mt-6 w-full max-w-md space-y-3" />

            <div className="mt-6 w-full max-w-md overflow-hidden rounded-lg border border-border bg-surface px-6 py-4 shadow-md">
                {children}
            </div>
        </div>
    );
}
