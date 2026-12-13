import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import { useCallback, useEffect, useState } from 'react';

type Metric = {
    label: string;
    count: number | null;
    available: boolean;
};

type Module = {
    name: string;
    metrics: Metric[];
};

type ModulesData = {
    modules: Module[];
    checkedAt: string;
};

export default function SuperAdminModules() {
    const [data, setData] = useState<ModulesData | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    const load = useCallback(async () => {
        setLoading(true);
        setError('');

        try {
            const response = await axios.get<{ data: ModulesData }>(
                '/super-admin/api/modules',
            );
            setData(response.data.data);
        } catch {
            setError('Unable to load module statistics.');
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void load();
    }, [load]);

    return (
        <AuthenticatedLayout>
            <Head title="P&D Module Overview" />

            <div className="app-page app-page-enter space-y-5">
                <section className="rounded-xl border border-slate-200 bg-white p-5 sm:p-6">
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <h1 className="text-xl font-bold text-slate-900 sm:text-2xl">
                                P&D Module Overview
                            </h1>
                            <p className="mt-1 text-sm text-slate-500">
                                Read-only operational record counts across six modules.
                            </p>
                        </div>

                        <button
                            type="button"
                            onClick={() => void load()}
                            disabled={loading}
                            className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium disabled:opacity-50"
                        >
                            {loading ? 'Loading...' : 'Refresh'}
                        </button>
                    </div>
                </section>

                {error && (
                    <p role="alert" className="text-sm text-red-700">
                        {error}
                    </p>
                )}

                {loading && !data && (
                    <p className="text-sm text-slate-500">
                        Loading module statistics...
                    </p>
                )}

                {data && (
                    <>
                        <section className="grid gap-4 lg:grid-cols-2">
                            {data.modules.map((module) => (
                                <div
                                    key={module.name}
                                    className="rounded-xl border border-slate-200 bg-white p-5 sm:p-6"
                                >
                                    <h2 className="text-lg font-bold text-slate-900">
                                        {module.name}
                                    </h2>

                                    <div className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
                                        {module.metrics.map((metric) => (
                                            <div
                                                key={metric.label}
                                                className="rounded-lg bg-slate-50 p-3"
                                            >
                                                <p className="text-xs text-slate-500">
                                                    {metric.label}
                                                </p>
                                                <p className="mt-2 text-xl font-bold text-slate-900 sm:text-2xl">
                                                    {metric.available && metric.count !== null
                                                        ? metric.count.toLocaleString()
                                                        : 'N/A'}
                                                </p>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </section>

                        <p className="text-xs text-slate-500">
                            Last checked: {new Date(data.checkedAt).toLocaleString()}.
                            Counts reflect database records, not module health or
                            governance status.
                        </p>
                    </>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
