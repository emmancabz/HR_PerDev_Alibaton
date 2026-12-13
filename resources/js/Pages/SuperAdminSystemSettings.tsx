import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import { useEffect, useState } from 'react';

type SettingsData = {
    application: {
        name: string;
        environment: string;
        timezone: string;
        debug: boolean;
    };
    authentication: {
        sessionLifetimeMinutes: number;
        sessionDriver: string;
        passwordResetExpiryMinutes: number;
    };
    infrastructure: {
        databaseDriver: string;
        cacheDriver: string;
        queueDriver: string;
    };
};

export default function SuperAdminSystemSettings() {
    const [data, setData] = useState<SettingsData | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    useEffect(() => {
        axios.get<{ data: SettingsData }>('/super-admin/api/system-settings')
            .then((response) => setData(response.data.data))
            .catch(() => setError('Unable to load system settings.'))
            .finally(() => setLoading(false));
    }, []);

    const sections = data ? [
        {
            title: 'Application',
            items: [
                ['Application Name', data.application.name],
                ['Environment', data.application.environment],
                ['Timezone', data.application.timezone],
                ['Debug Mode', data.application.debug ? 'Enabled' : 'Disabled'],
            ],
        },
        {
            title: 'Authentication',
            items: [
                ['Session Lifetime', `${data.authentication.sessionLifetimeMinutes} minutes`],
                ['Session Driver', data.authentication.sessionDriver],
                ['Password Reset Expiry', `${data.authentication.passwordResetExpiryMinutes} minutes`],
            ],
        },
        {
            title: 'Infrastructure',
            items: [
                ['Database Driver', data.infrastructure.databaseDriver],
                ['Cache Driver', data.infrastructure.cacheDriver],
                ['Queue Driver', data.infrastructure.queueDriver],
            ],
        },
    ] : [];

    return (
        <AuthenticatedLayout>
            <Head title="System Settings" />

            <div className="app-page app-page-enter space-y-5">
                <section className="rounded-xl border border-slate-200 bg-white p-5 sm:p-6">
                    <h1 className="text-xl font-bold text-slate-900 sm:text-2xl">
                        System Settings
                    </h1>
                    <p className="mt-1 text-sm text-slate-500">
                        Read-only overview of current application configuration.
                    </p>
                </section>

                {loading && <p className="text-sm text-slate-500">Loading settings...</p>}
                {error && <p role="alert" className="text-sm text-red-700">{error}</p>}

                {sections.map((section) => (
                    <section
                        key={section.title}
                        className="rounded-xl border border-slate-200 bg-white p-5 sm:p-6"
                    >
                        <h2 className="text-lg font-bold text-slate-900">
                            {section.title}
                        </h2>

                        <dl className="mt-5 divide-y divide-slate-100">
                            {section.items.map(([label, value]) => (
                                <div
                                    key={label}
                                    className="flex flex-wrap justify-between gap-3 py-3 text-sm"
                                >
                                    <dt className="text-slate-500">{label}</dt>
                                    <dd className="font-semibold text-slate-900">{value}</dd>
                                </div>
                            ))}
                        </dl>
                    </section>
                ))}
            </div>
        </AuthenticatedLayout>
    );
}
