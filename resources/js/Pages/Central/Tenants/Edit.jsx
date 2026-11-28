import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import CentralLayout from '@/Layouts/CentralLayout';
import { Head, Link, useForm } from '@inertiajs/react';

export default function Edit({ tenant }) {
    const { data, setData, put, processing, errors } = useForm({
        name: tenant.name,
    });

    const submit = (event) => {
        event.preventDefault();

        put(route('central.tenants.update', tenant.id));
    };

    return (
        <CentralLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800">
                    Edit {tenant.name}
                </h2>
            }
        >
            <Head title={`Edit ${tenant.name}`} />

            <div className="py-12">
                <div className="mx-auto max-w-3xl sm:px-6 lg:px-8">
                    <form
                        onSubmit={submit}
                        className="space-y-6 bg-white p-6 shadow-sm sm:rounded-lg"
                    >
                        <div>
                            <InputLabel htmlFor="name" value="Name" />

                            <TextInput
                                id="name"
                                value={data.name}
                                onChange={(event) =>
                                    setData('name', event.target.value)
                                }
                                className="mt-1 block w-full"
                                isFocused
                                required
                            />

                            <InputError message={errors.name} className="mt-2" />
                        </div>

                        <div>
                            <InputLabel value="Id" />
                            <p className="mt-1 text-sm text-gray-900">
                                {tenant.id}
                            </p>
                            <p className="mt-1 text-sm text-gray-500">
                                The id and database never change.
                            </p>
                        </div>

                        <div className="flex items-center gap-4">
                            <PrimaryButton disabled={processing}>
                                Save
                            </PrimaryButton>

                            <Link
                                href={route('central.tenants.show', tenant.id)}
                                className="text-sm text-gray-600 hover:text-gray-900"
                            >
                                Cancel
                            </Link>
                        </div>
                    </form>
                </div>
            </div>
        </CentralLayout>
    );
}
