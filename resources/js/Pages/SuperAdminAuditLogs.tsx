import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import { useCallback, useEffect, useRef, useState } from 'react';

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
    ['MODULE_ACCESS','Module Access'],
    ['ROLE_PERMISSION_CHANGED','Role Permission Changed'],
    ['LOGOUT','Logout'],
];

export default function SuperAdminAuditLogs() {
    const [records, setRecords] = useState<AuditEvent[]>([]);
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [total, setTotal] = useState(0);
    const [eventType, setEventType] = useState('');
    const [outcome, setOutcome] = useState('');
    const [actor, setActor] = useState('');
    const [severity, setSeverity] = useState('');
    const [from, setFrom] = useState('');
    const [to, setTo] = useState('');
    const requestSequence = useRef(0);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    const load = useCallback(async () => {
        const sequence = ++requestSequence.current;
        setLoading(true);
        setError('');

        try {
            const response = await axios.get<{ data: AuditData }>(
                '/super-admin/api/audit-logs',
                { params: {
                    page,
                    ...(eventType ? { eventType } : {}),
                    ...(outcome ? { outcome } : {}),
                    ...(actor.trim() ? { actor: actor.trim() } : {}),
                    ...(severity ? { severity } : {}),
                    ...(from ? { from } : {}),
                    ...(to ? { to } : {}),
                }},
            );

            if (sequence !== requestSequence.current) return;

            const result = response.data.data;
            setRecords(result.items);
            setLastPage(result.pagination.lastPage);
            setTotal(result.pagination.total);
        } catch {
            if (sequence === requestSequence.current) {
                setError('Unable to load audit logs. Check the filters and retry.');
            }
        } finally {
            if (sequence === requestSequence.current) {
                setLoading(false);
            }
        }
    }, [page, eventType, outcome, actor, severity, from, to]);

    useEffect(() => {
        void load();

        return () => {
            requestSequence.current++;
        };
    }, [load]);

    return (
        <AuthenticatedLayout>
            <Head title="Audit Logs" />

            <div className="app-page app-page-enter space-y-5">
                <section className="rounded-xl border border-slate-200 bg-white p-5 sm:p-6">
                    <h1 className="text-xl font-bold text-slate-900 sm:text-2xl">Audit Logs</h1>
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
                            <option value="Expired">Expired</option>
                        </select>

                        <input
                            type="search"
                            aria-label="Search audit actor"
                            placeholder="Search actor..."
                            value={actor}
                            onChange={event => {
                                setActor(event.target.value);
                                setPage(1);
                            }}
                            className="rounded-lg border-slate-300 text-sm"
                        />

                        <select
                            aria-label="Severity"
                            value={severity}
                            onChange={event => {
                                setSeverity(event.target.value);
                                setPage(1);
                            }}
                            className="rounded-lg border-slate-300 text-sm"
                        >
                            <option value="">All Severities</option>
                            <option value="Info">Info</option>
                            <option value="Warning">Warning</option>
                            <option value="Critical">Critical</option>
                        </select>

                        <label className="text-xs text-slate-500">
                            From
                            <input
                                type="date"
                                value={from}
                                onChange={event => {
                                    setFrom(event.target.value);
                                    if (to && event.target.value > to) setTo('');
                                    setPage(1);
                                }}
                                className="block rounded-lg border-slate-300 text-sm"
                            />
                        </label>

                        <label className="text-xs text-slate-500">
                            To
                            <input
                                type="date"
                                min={from || undefined}
                                value={to}
                                onChange={event => {
                                    setTo(event.target.value);
                                    setPage(1);
                                }}
                                className="block rounded-lg border-slate-300 text-sm"
                            />
                        </label>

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

                <section className="overflow-hidden rounded-xl border border-slate-200 bg-white">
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
