import ConfirmDialog from '@/Components/ConfirmDialog';
import InputLabel from '@/Components/InputLabel';
import ListRegion from '@/Components/ListRegion';
import PageHeader from '@/Components/PageHeader';
import Pagination from '@/Components/Pagination';
import ResponsiveTable from '@/Components/ResponsiveTable';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge from '@/Components/StatusBadge';
import TextInput from '@/Components/TextInput';
import AreaLayout from '@/Layouts/AreaLayout';
import { useAreaRoute } from '@/lib/areaRoute';
import { useListState } from '@/lib/useListState';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

const selectClass =
    'min-h-11 rounded-md border-border bg-surface text-sm text-text shadow-sm focus:border-brand focus:outline-none focus-visible:ring-2 focus-visible:ring-brand';

export default function Index({ contacts, filters, tags }) {
    const areaRoute = useAreaRoute();
    const { data, setData, get, processing } = useForm({
        q: filters.q ?? '',
        tag: filters.tag ?? '',
    });
    const [deleting, setDeleting] = useState(null);
    const remove = useForm({});
    const filtered = (filters.q ?? '') !== '' || (filters.tag ?? '') !== '';
    const list = useListState(contacts.data.length);

    const visit = (tag = data.tag) => {
        router.get(areaRoute('contacts.index'), { q: data.q, tag }, { preserveState: true, replace: true });
    };

    const submit = (event) => {
        event.preventDefault();

        get(areaRoute('contacts.index'), {
            preserveState: true,
            replace: true,
        });
    };

    const clear = () => {
        setData({ q: '', tag: '' });
        router.get(areaRoute('contacts.index'), { q: '', tag: '' }, { preserveState: true, replace: true });
    };

    return (
        <AreaLayout>
            <Head title="Contacts" />

            <div className="ui-page">
                <PageHeader
                    title="Contacts"
                    description="People and companies in this workspace."
                    actions={
                        <>
                            <Link
                                href={areaRoute('imports.create')}
                                className="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-md border border-border bg-surface px-4 text-sm font-semibold text-text shadow-sm transition-colors duration-200 hover:bg-surface-muted focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                            >
                                Import CSV
                            </Link>
                            <Link
                                href={areaRoute('contacts.create')}
                                className="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-md bg-brand px-4 text-sm font-semibold text-brand-contrast transition-opacity duration-200 hover:opacity-90 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                            >
                                New contact
                            </Link>
                        </>
                    }
                />

                <form onSubmit={submit} className="ui-card flex flex-col gap-3 p-4 sm:flex-row sm:items-end">
                    <div className="min-w-0 flex-1">
                        <InputLabel htmlFor="contact-search" value="Search" />
                        <TextInput
                            id="contact-search"
                            value={data.q}
                            onChange={(event) => setData('q', event.target.value)}
                            placeholder="Name, email, phone or company"
                            brand
                            className="mt-1 w-full"
                        />
                    </div>
                    <div>
                        <InputLabel htmlFor="contact-tag" value="Tag" />
                        <select
                            id="contact-tag"
                            value={data.tag}
                            onChange={(event) => {
                                const tag = event.target.value;
                                setData('tag', tag);
                                visit(tag);
                            }}
                            className={`mt-1 ${selectClass}`}
                        >
                            <option value="">All tags</option>
                            {tags.map((tag) => (
                                <option key={tag.id} value={String(tag.id)}>
                                    {tag.name}
                                </option>
                            ))}
                        </select>
                    </div>
                    <SecondaryButton type="submit" processing={processing}>
                        Search
                    </SecondaryButton>
                </form>

                <div className="ui-card">
                    <ListRegion
                        status={list.status}
                        onRetry={list.retry}
                        brand
                        emptyTitle={filtered ? 'No contacts match these filters' : 'No contacts yet'}
                        emptyMessage={
                            filtered
                                ? 'Try a different search or tag.'
                                : 'Add a contact or import a CSV file.'
                        }
                        emptyAction={
                            filtered
                                ? { label: 'Clear filters', onClick: clear }
                                : { label: 'New contact', href: areaRoute('contacts.create'), brand: true }
                        }
                    >
                        <ResponsiveTable
                            caption="Contacts"
                            rows={contacts.data}
                            rowKey={(contact) => contact.id}
                            columns={[
                                {
                                    key: 'name',
                                    header: 'Name',
                                    cell: (contact) => (
                                        <Link
                                            href={areaRoute('contacts.show', contact.id)}
                                            className="font-medium text-brand hover:text-accent focus:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                                        >
                                            {contact.name}
                                        </Link>
                                    ),
                                },
                                { key: 'email', header: 'Email', cell: (contact) => contact.email },
                                { key: 'phone', header: 'Phone', cell: (contact) => contact.phone },
                                { key: 'company', header: 'Company', cell: (contact) => contact.company },
                                {
                                    key: 'tags',
                                    header: 'Tags',
                                    cell: (contact) => (
                                        <div className="flex flex-wrap gap-1">
                                            {contact.tags.map((tag) => (
                                                <StatusBadge key={tag.id} tone="user" label={tag.name} />
                                            ))}
                                        </div>
                                    ),
                                },
                                {
                                    key: 'shared',
                                    header: 'Shared',
                                    cell: (contact) => (contact.is_shared ? <StatusBadge status="shared" /> : '—'),
                                },
                                { key: 'owner', header: 'Owner', cell: (contact) => contact.owner ?? '—' },
                                {
                                    key: 'actions',
                                    header: 'Actions',
                                    cell: (contact) => (
                                        <div className="flex flex-wrap gap-x-4">
                                            {contact.canUpdate && (
                                                <Link
                                                    href={areaRoute('contacts.edit', contact.id)}
                                                    className="inline-flex min-h-11 items-center font-medium text-brand hover:text-accent focus:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                                                >
                                                    Edit
                                                </Link>
                                            )}
                                            {contact.canDelete && (
                                                <button
                                                    type="button"
                                                    onClick={() => setDeleting(contact)}
                                                    className="inline-flex min-h-11 cursor-pointer items-center font-medium text-danger hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-danger"
                                                >
                                                    Delete
                                                </button>
                                            )}
                                        </div>
                                    ),
                                },
                            ]}
                        />
                    </ListRegion>
                    {list.status === 'ready' && <Pagination links={contacts.links} brand />}
                </div>
            </div>

            <ConfirmDialog
                open={deleting !== null}
                title={`Delete ${deleting?.name ?? 'contact'}`}
                message="This removes the contact and its notes."
                confirmLabel="Delete"
                tone="danger"
                brand
                processing={remove.processing}
                onClose={() => setDeleting(null)}
                onConfirm={() => {
                    remove.delete(areaRoute('contacts.destroy', deleting.id), {
                        preserveScroll: true,
                        onFinish: () => setDeleting(null),
                    });
                }}
            />
        </AreaLayout>
    );
}
