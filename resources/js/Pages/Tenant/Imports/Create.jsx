import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PageHeader from '@/Components/PageHeader';
import PrimaryButton from '@/Components/PrimaryButton';
import AreaLayout from '@/Layouts/AreaLayout';
import { useAreaRoute } from '@/lib/areaRoute';
import { Head, Link, useForm } from '@inertiajs/react';

export default function Create() {
    const areaRoute = useAreaRoute();
    const form = useForm({
        file: null,
    });

    const submit = (event) => {
        event.preventDefault();

        form.post(areaRoute('imports.store'), {
            forceFormData: true,
        });
    };

    return (
        <AreaLayout>
            <Head title="Import contacts" />

            <div className="ui-page max-w-3xl">
                    <form
                        onSubmit={submit}
                        className="ui-card space-y-6 p-4 sm:p-6"
                    >
                        <PageHeader
                            title="Import CSV"
                            description="Each row becomes a contact."
                            actions={
                                <Link
                                    href={areaRoute('imports.index')}
                                    className="inline-flex min-h-11 items-center text-sm font-medium text-brand hover:text-accent focus:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                                >
                                    Recent imports
                                </Link>
                            }
                        />

                        <div className="space-y-2 text-sm text-gray-600">
                            <p>The file must be:</p>
                            <ul className="list-disc space-y-1 pl-5">
                                <li>A .csv or .txt file, up to 5 MB, saved as UTF-8 text.</li>
                                <li>
                                    Headed by a row with a name column. Email, phone,
                                    company, and tags are optional. Other columns are ignored.
                                </li>
                                <li>
                                    At most 10,000 contacts. Several tags in one cell are
                                    separated by a semicolon.
                                </li>
                                <li>
                                    The only import you have running. Wait for the current
                                    one to finish before starting another.
                                </li>
                            </ul>
                            <p>
                                Each contact is private and belongs to you. A row is skipped
                                when it is invalid, or when that email is already yours.
                            </p>
                            <a
                                href={areaRoute('imports.sample')}
                                className="inline-flex font-medium text-brand hover:text-accent"
                            >
                                Download a sample CSV
                            </a>
                        </div>

                        <div>
                            <InputLabel htmlFor="file" value="CSV file" />
                            <input
                                id="file"
                                type="file"
                                accept=".csv,.txt,text/csv,text/plain"
                                onChange={(event) =>
                                    form.setData('file', event.target.files?.[0] ?? null)
                                }
                                className="mt-1 block w-full text-sm text-gray-700"
                            />
                            <InputError message={form.errors.file} className="mt-2" />
                        </div>

                        <div className="flex items-center justify-between gap-3">
                            <Link
                                href={areaRoute('contacts.index')}
                                className="text-sm font-medium text-brand hover:text-accent"
                            >
                                Back to contacts
                            </Link>

                            <PrimaryButton brand processing={form.processing} disabled={!form.data.file}>
                                Start import
                            </PrimaryButton>
                        </div>
                    </form>
            </div>
        </AreaLayout>
    );
}
