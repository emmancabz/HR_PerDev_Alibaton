import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import { useCallback, useEffect, useState } from 'react';

type HealthData = {
    application: {
        status: string;
        environment: string;
        framework: string;
        phpVersion: string;
        serverTime: string;
    };
    services: {
        name: string;
        status: string;
    }[];
};

export default function SuperAdminSystemHealth() {
    const [data, setData] = useState<HealthData | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    const load = useCallback(async () => {
        setLoading(true);
        setError('');

        try {
            const response = await axios.get<{ data: HealthData }>(
                '/super-admin/api/system-health',
            );
            setData(response.data.data);
        } catch {
            setError('Unable to retrieve system health information.');
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void load();
    }, [load]);

    return (
        <AuthenticatedLayout>
            <Head title="System Health" />

            <div className="app-page app-page-enter space-y-5">
                <section className="rounded-xl border border-slate-200 bg-white p-5 sm:p-6">
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <h1 className="text-xl font-bold text-slate-900 sm:text-2xl">
                                System Health
                            </h1>
                            <p className="mt-1 text-sm text-slate-500">
                                Read-only application and infrastructure monitoring.
                            </p>
                        </div>

                        <button
                            type="button"
                            onClick={() => void load()}
                            disabled={loading}
                            className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium disabled:opacity-50"
                        >
                            {loading ? 'Checking...' : 'Refresh Status'}
                        </button>
                    </div>
                </section>

                {error && (
                    <p role="alert" className="rounded-xl bg-red-50 p-4 text-sm text-red-700">
                        {error}
                    </p>
                )}

                {loading && !data && (
                    <p className="text-sm text-slate-500">Checking services...</p>
                )}

                {data && (
                    <>
                        <section className="grid gap-4 md:grid-cols-3">
                            {data.services.map((service) => (
                                <div
                                    key={service.name}
                                    className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"
                                >
                                    <p className="text-sm font-medium text-slate-600">
                                        {service.name}
                                    </p>

                                    <p className={
                                        'mt-3 text-xl font-bold ' +
                                        (['Operational', 'Reachable'].includes(service.status)
                                            ? 'text-emerald-700'
                                            : service.status === 'Unavailable'
                                                ? 'text-red-700'
                                                : 'text-slate-500')
                                    }>
                                        {service.status}
                                    </p>
                                </div>
                            ))}
                        </section>

                        <section className="rounded-xl border border-slate-200 bg-white p-5 sm:p-6">
                            <h2 className="text-lg font-bold text-slate-900">
                                Application Information
                            </h2>

                            <dl className="mt-5 grid gap-5 sm:grid-cols-2">
                                <div>
                                    <dt className="text-sm text-slate-500">Application Status</dt>
                                    <dd className="mt-1 font-semibold text-slate-900">
                                        {data.application.status}
                                    </dd>
                                </div>

                                <div>
                                    <dt className="text-sm text-slate-500">Environment</dt>
                                    <dd className="mt-1 font-semibold text-slate-900">
                                        {data.application.environment}
                                    </dd>
                                </div>

                                <div>
                                    <dt className="text-sm text-slate-500">Laravel Version</dt>
                                    <dd className="mt-1 font-semibold text-slate-900">
                                        {data.application.framework}
                                    </dd>
                                </div>

                                <div>
                                    <dt className="text-sm text-slate-500">PHP Version</dt>
                                    <dd className="mt-1 font-semibold text-slate-900">
                                        {data.application.phpVersion}
                                    </dd>
                                </div>

                                <div>
                                    <dt className="text-sm text-slate-500">Last Checked</dt>
                                    <dd className="mt-1 font-semibold text-slate-900">
                                        {new Date(data.application.serverTime).toLocaleString()}
                                    </dd>
                                </div>
                            </dl>
                        </section>

                        <p className="text-xs text-slate-500">
                            Status reflects application, database, Redis, and configured
                            module endpoint connectivity at the last check.
                            Reachable does not guarantee that every module workflow
                            is functioning correctly.
                        </p>
                    </>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
