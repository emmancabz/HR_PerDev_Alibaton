import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import { useCallback, useEffect, useState } from 'react';

type AuditEvent = {
    id: string;
    actor: string;
    eventType: string;
    outcome: string;
    severity: string;
    flagged: boolean;
    occurredAt: string | null;
};

type AuditData = {
    items: AuditEvent[];
    pagination: {
        currentPage: number;
        lastPage: number;
        perPage: number;
        total: number;
    };
};

const eventOptions = [
    ['','All Events'],
    ['ACCOUNT_CREATED','Account Created'],
    ['ACCOUNT_UPDATED','Account Updated'],
    ['ACCOUNT_ROLE_CHANGED','Role Changed'],
    ['ACCOUNT_ACCESS_DEACTIVATED','Access Deactivated'],
    ['ACCOUNT_ACCESS_RESTORED','Access Restored'],
    ['ACCOUNT_ACCESS_SUSPENDED','Access Suspended'],
    ['ACCOUNT_SETUP_INVITATION','Setup Invitation'],
    ['ACCOUNT_ARCHIVED','Account Archived'],
    ['ACCOUNT_RESTORED','Account Restored'],
    ['ACCOUNT_IDENTITY_DELETED','Identity Deleted'],
    ['LOGIN_SUCCESS','Login Success'],
    ['LOGIN_FAILED','Login Failed'],
    ['LOGIN_RATE_LIMITED','Login Rate Limited'],
    ['LOGIN_BLOCKED_ACCESS_STATUS','Login Blocked'],
    ['SESSION_TIMEOUT','Session Timeout'],
];

export default function SuperAdminAuditLogs() {
    const [records, setRecords] = useState<AuditEvent[]>([]);
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [total, setTotal] = useState(0);
    const [eventType, setEventType] = useState('');
    const [outcome, setOutcome] = useState('');
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    const load = useCallback(async () => {
        setLoading(true);
        setError('');

        try {
            const response = await axios.get<{ data: AuditData }>(
                '/super-admin/api/audit-logs',
                { params: {
                    page,
                    ...(eventType ? { eventType } : {}),
                    ...(outcome ? { outcome } : {}),
                }},
            );

            const result = response.data.data;
            setRecords(result.items);
            setLastPage(result.pagination.lastPage);
            setTotal(result.pagination.total);
        } catch {
            setError('Unable to load audit logs.');
        } finally {
            setLoading(false);
        }
    }, [page, eventType, outcome]);

    useEffect(() => {
        void load();
    }, [load]);

    return (
        <AuthenticatedLayout>
            <Head title="Audit Logs" />

            <div className="space-y-6">
                <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h1 className="text-2xl font-bold text-slate-900">Audit Logs</h1>
                    <p className="mt-1 text-sm text-slate-500">
                        Read-only account and security activity history.
                    </p>

                    <div className="mt-5 flex flex-wrap gap-3">
                        <select
                            aria-label="Event type"
                            value={eventType}
                            onChange={(e) => {
                                setEventType(e.target.value);
                                setPage(1);
                            }}
                            className="rounded-lg border-slate-300 text-sm"
                        >
                            {eventOptions.map(([value, label]) => (
                                <option key={value} value={value}>{label}</option>
                            ))}
                        </select>

                        <select
                            aria-label="Outcome"
                            value={outcome}
                            onChange={(e) => {
                                setOutcome(e.target.value);
                                setPage(1);
                            }}
                            className="rounded-lg border-slate-300 text-sm"
                        >
                            <option value="">All Outcomes</option>
                            <option value="Success">Success</option>
                            <option value="Failed">Failed</option>
                            <option value="Blocked">Blocked</option>
                        </select>

                        <button
                            type="button"
                            onClick={() => void load()}
                            disabled={loading}
                            className="rounded-lg border border-slate-300 px-4 py-2 text-sm disabled:opacity-50"
                        >
                            {loading ? 'Loading...' : 'Refresh'}
                        </button>
                    </div>
                </section>

                {error && (
                    <p role="alert" className="rounded-lg bg-red-50 p-4 text-sm text-red-700">
                        {error}
                    </p>
                )}

                <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div className="flex justify-between border-b px-6 py-4">
                        <h2 className="font-semibold text-slate-900">Activity History</h2>
                        <span className="text-sm text-slate-500">{total} records</span>
                    </div>

                    <div className="overflow-x-auto">
                        <table className="min-w-full text-left text-sm">
                            <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                                <tr>
                                    <th className="px-4 py-3">Date</th>
                                    <th className="px-4 py-3">Actor</th>
                                    <th className="px-4 py-3">Event</th>
                                    <th className="px-4 py-3">Outcome</th>
                                    <th className="px-4 py-3">Severity</th>
                                    <th className="px-4 py-3">Flagged</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {records.map((event) => (
                                    <tr key={event.id}>
                                        <td className="whitespace-nowrap px-4 py-3">
                                            {event.occurredAt
                                                ? new Date(event.occurredAt).toLocaleString()
                                                : 'Unknown'}
                                        </td>
                                        <td className="px-4 py-3">{event.actor}</td>
                                        <td className="px-4 py-3 font-medium">
                                            {event.eventType.replace(/_/g, ' ')}
                                        </td>
                                        <td className="px-4 py-3">{event.outcome}</td>
                                        <td className="px-4 py-3">{event.severity}</td>
                                        <td className="px-4 py-3">{event.flagged ? 'Yes' : 'No'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>

                        {!loading && records.length === 0 && (
                            <p className="py-8 text-center text-sm text-slate-500">
                                No matching audit records.
                            </p>
                        )}
                    </div>

                    <div className="flex items-center justify-between border-t px-6 py-4">
                        <span className="text-sm text-slate-500">
                            Page {page} of {lastPage}
                        </span>

                        <div className="flex gap-2">
                            <button
                                type="button"
                                disabled={loading || page <= 1}
                                onClick={() => setPage((value) => value - 1)}
                                className="rounded-lg border px-3 py-2 text-sm disabled:opacity-40"
                            >
                                Previous
                            </button>
                            <button
                                type="button"
                                disabled={loading || page >= lastPage}
                                onClick={() => setPage((value) => value + 1)}
                                className="rounded-lg border px-3 py-2 text-sm disabled:opacity-40"
                            >
                                Next
                            </button>
                        </div>
                    </div>
                </section>
            </div>
        </AuthenticatedLayout>
    );
}
