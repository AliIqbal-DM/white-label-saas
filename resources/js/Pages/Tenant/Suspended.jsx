import { Head } from '@inertiajs/react';

export default function Suspended({ appName }) {
    return (
        <div>
            <Head title="Suspended" />
            <h1>This account is suspended</h1>
            <p>{appName}</p>
        </div>
    );
}
