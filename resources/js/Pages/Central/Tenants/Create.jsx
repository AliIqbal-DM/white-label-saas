import CentralLayout from '@/Layouts/CentralLayout';
import { Head } from '@inertiajs/react';

export default function Create({ steps }) {
    return (
        <CentralLayout
            header={
                <h2 className="text-xl font-semibold leading-tight text-gray-800">
                    New tenant
                </h2>
            }
        >
            <Head title="New tenant" />

            <div className="py-12">
                <div className="mx-auto max-w-3xl sm:px-6 lg:px-8">
                    <ol className="space-y-2 bg-white p-6 shadow-sm sm:rounded-lg">
                        {steps.map((step, index) => (
                            <li key={step.key} className="text-sm text-gray-800">
                                {index + 1}. {step.label}
                            </li>
                        ))}
                    </ol>
                </div>
            </div>
        </CentralLayout>
    );
}
