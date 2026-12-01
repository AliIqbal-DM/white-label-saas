import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import AreaLayout from '@/Layouts/AreaLayout';
import { useAreaRoute } from '@/lib/areaRoute';
import { Head, useForm, usePage } from '@inertiajs/react';

export default function Edit({ user }) {
    const areaRoute = useAreaRoute();
    const impersonating = Boolean(usePage().props.impersonation);
    const profile = useForm({
        name: user.name,
        email: user.email,
        current_password: '',
    });
    const password = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const saveProfile = (event) => {
        event.preventDefault();

        profile.put(areaRoute('account.profile.update'), {
            preserveState: 'errors',
            onSuccess: () => profile.reset('current_password'),
        });
    };

    const savePassword = (event) => {
        event.preventDefault();

        password.put(areaRoute('account.password.update'), {
            preserveState: 'errors',
            onSuccess: () => password.reset(),
        });
    };

    return (
        <AreaLayout>
            <Head title="My account" />

            <div className="py-8">
                <div className="mx-auto max-w-3xl space-y-6 sm:px-6 lg:px-8">
                    <h1 className="text-xl font-semibold text-gray-900">My account</h1>

                    <form
                        onSubmit={saveProfile}
                        className="space-y-6 bg-white p-6 shadow-sm sm:rounded-lg"
                    >
                        <h2 className="text-lg font-medium text-gray-900">Profile</h2>

                        <div>
                            <InputLabel htmlFor="name" value="Name" />
                            <TextInput
                                id="name"
                                value={profile.data.name}
                                onChange={(event) => profile.setData('name', event.target.value)}
                                className="mt-1 block w-full"
                                brand
                                isFocused
                                required
                            />
                            <InputError message={profile.errors.name} className="mt-2" />
                        </div>

                        {impersonating ? (
                            <p className="rounded-md bg-amber-50 p-4 text-sm text-amber-950">
                                Email changes are disabled during impersonation.
                            </p>
                        ) : (
                            <div>
                                <InputLabel htmlFor="email" value="Email" />
                                <TextInput
                                    id="email"
                                    type="email"
                                    value={profile.data.email}
                                    onChange={(event) => profile.setData('email', event.target.value)}
                                    className="mt-1 block w-full"
                                    brand
                                    required
                                />
                                <InputError message={profile.errors.email} className="mt-2" />
                            </div>
                        )}

                        <div>
                            <InputLabel htmlFor="profile_current_password" value="Current password" />
                            <TextInput
                                id="profile_current_password"
                                type="password"
                                value={profile.data.current_password}
                                onChange={(event) => profile.setData('current_password', event.target.value)}
                                className="mt-1 block w-full"
                                brand
                                autoComplete="current-password"
                                required
                            />
                            <InputError message={profile.errors.current_password} className="mt-2" />
                        </div>

                        <PrimaryButton brand disabled={profile.processing}>
                            Save profile
                        </PrimaryButton>
                    </form>

                    {impersonating ? (
                        <section className="bg-white p-6 shadow-sm sm:rounded-lg">
                            <h2 className="text-lg font-medium text-gray-900">Change password</h2>
                            <p className="mt-2 rounded-md bg-amber-50 p-4 text-sm text-amber-950">
                                Password changes are disabled during impersonation.
                            </p>
                        </section>
                    ) : (
                    <form
                        onSubmit={savePassword}
                        className="space-y-6 bg-white p-6 shadow-sm sm:rounded-lg"
                    >
                        <h2 className="text-lg font-medium text-gray-900">Change password</h2>

                        <div>
                            <InputLabel htmlFor="current_password" value="Current password" />
                            <TextInput
                                id="current_password"
                                type="password"
                                value={password.data.current_password}
                                onChange={(event) => password.setData('current_password', event.target.value)}
                                className="mt-1 block w-full"
                                brand
                                autoComplete="current-password"
                                required
                            />
                            <InputError message={password.errors.current_password} className="mt-2" />
                        </div>

                        <div>
                            <InputLabel htmlFor="password" value="New password" />
                            <TextInput
                                id="password"
                                type="password"
                                value={password.data.password}
                                onChange={(event) => password.setData('password', event.target.value)}
                                className="mt-1 block w-full"
                                brand
                                autoComplete="new-password"
                                required
                            />
                            <InputError message={password.errors.password} className="mt-2" />
                        </div>

                        <div>
                            <InputLabel htmlFor="password_confirmation" value="Confirm password" />
                            <TextInput
                                id="password_confirmation"
                                type="password"
                                value={password.data.password_confirmation}
                                onChange={(event) => password.setData('password_confirmation', event.target.value)}
                                className="mt-1 block w-full"
                                brand
                                autoComplete="new-password"
                                required
                            />
                        </div>

                        <PrimaryButton brand disabled={password.processing}>
                            Change password
                        </PrimaryButton>
                    </form>
                    )}
                </div>
            </div>
        </AreaLayout>
    );
}
