import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import { RefreshCw, ShieldCheck } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';

type Metrics = {
    totalAccounts: number;
    mfaEnabled: number;
    mfaNotEnabled: number;
    successfulLoginsToday: number;
    failedLoginsToday: number;
    flaggedEventsToday: number;
    activeTrackedSessions: number;
};

type SecurityEvent = {
    id: string;
    eventType: string;
    outcome: string;
    severity: string;
    flagged: boolean;
    occurredAt: string | null;
};

type SecurityData = {
    metrics: Metrics;
    recentEvents: SecurityEvent[];
};

export default function SuperAdminSecurity() {
    const [data, setData] = useState<SecurityData | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);

    const loadSecurity = useCallback(async () => {
        setLoading(true);
        setError(null);

        try {
            const response = await axios.get<{ data: SecurityData }>(
                '/super-admin/api/security',
            );

            setData(response.data.data);
        } catch {
            setError('Unable to load security records. Please try again.');
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void loadSecurity();
    }, [loadSecurity]);

    const cards = data ? [
        { label: 'Total Accounts', value: data.metrics.totalAccounts },
        { label: 'MFA Enabled', value: data.metrics.mfaEnabled },
        { label: 'MFA Not Enabled', value: data.metrics.mfaNotEnabled },
        { label: 'Successful Logins Today', value: data.metrics.successfulLoginsToday },
        { label: 'Failed Logins Today', value: data.metrics.failedLoginsToday },
        { label: 'Flagged Events Today', value: data.metrics.flaggedEventsToday },
        { label: 'Active Tracked Sessions', value: data.metrics.activeTrackedSessions },
    ] : [];

    return (
        <AuthenticatedLayout>
            <Head title="Security Center" />

            <div className="app-page app-page-enter space-y-5">
                <section className="rounded-xl border border-slate-200 bg-white p-5 sm:p-6">
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        <div className="flex items-center gap-3">
                            <ShieldCheck className="h-7 w-7 text-amber-600" />
                            <div>
                                <h1 className="text-xl font-bold text-slate-900 sm:text-2xl">
                                    Security Center
                                </h1>
                                <p className="mt-1 text-sm text-slate-500">
                                    Read-only account security and authentication monitoring.
                                </p>
                            </div>
                        </div>

                        <button
                            type="button"
                            onClick={() => void loadSecurity()}
                            disabled={loading}
                            className="inline-flex items-center gap-2 rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                        >
                            <RefreshCw className="h-4 w-4" />
                            {loading ? 'Loading...' : 'Refresh'}
                        </button>
                    </div>
                </section>

                {error && (
                    <div role="alert" className="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                        {error}
                    </div>
                )}

                {loading && !data && (
                    <p className="text-sm text-slate-500">Loading security records...</p>
                )}

                {data && (
                    <>
                        <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            {cards.map((card) => (
                                <div
                                    key={card.label}
                                    className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm"
                                >
                                    <p className="text-sm text-slate-500">{card.label}</p>
                                    <p className="mt-2 text-3xl font-bold text-slate-900">
                                        {card.value.toLocaleString()}
                                    </p>
                                </div>
                            ))}
                        </section>

                        <section className="rounded-xl border border-slate-200 bg-white p-5 sm:p-6">
                            <h2 className="text-lg font-bold text-slate-900">
                                Recent Security Events
                            </h2>
                            <p className="mt-1 text-sm text-slate-500">
                                Latest 25 recorded events. No sensitive session identifiers are displayed.
                            </p>

                            <div className="mt-5 overflow-x-auto">
                                <table className="min-w-full text-left text-sm">
                                    <thead className="border-b bg-slate-50 text-xs uppercase text-slate-500">
                                        <tr>
                                            <th className="px-4 py-3">Event</th>
                                            <th className="px-4 py-3">Outcome</th>
                                            <th className="px-4 py-3">Severity</th>
                                            <th className="px-4 py-3">Flagged</th>
                                            <th className="px-4 py-3">Occurred At</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {data.recentEvents.map((event) => (
                                            <tr key={event.id}>
                                                <td className="px-4 py-3 font-medium text-slate-900">
                                                    {event.eventType.replace(/_/g, ' ')}
                                                </td>
                                                <td className="px-4 py-3 text-slate-600">
                                                    {event.outcome}
                                                </td>
                                                <td className="px-4 py-3 text-slate-600">
                                                    {event.severity}
                                                </td>
                                                <td className="px-4 py-3 text-slate-600">
                                                    {event.flagged ? 'Yes' : 'No'}
                                                </td>
                                                <td className="px-4 py-3 text-slate-600">
                                                    {event.occurredAt
                                                        ? new Date(event.occurredAt).toLocaleString()
                                                        : 'Unknown'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>

                                {data.recentEvents.length === 0 && (
                                    <p className="py-8 text-center text-sm text-slate-500">
                                        No security events recorded yet.
                                    </p>
                                )}
                            </div>
                        </section>

                        <p className="text-xs text-slate-500">
                            Active tracked sessions are based on session activity expiry,
                            not guaranteed live browser connections. Today's metrics use
                            the application server's configured timezone.
                        </p>
                    </>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
