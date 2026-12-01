import { usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import AppLayout from '@/Layouts/AppLayout';

export default function AreaLayout({ children }) {
    const area = usePage().props.area;
    const Layout = area === 'admin' ? AdminLayout : AppLayout;

    return <Layout>{children}</Layout>;
}
