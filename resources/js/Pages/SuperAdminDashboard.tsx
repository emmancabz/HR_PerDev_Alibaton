import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';
import axios from 'axios';
import { ArrowRight, ClipboardCheck, FileText, LayoutDashboard, Network, RefreshCw, Settings, ShieldCheck, TrendingUp, Users } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import {
    Cell,
    Legend,
    Pie,
    PieChart,
    ResponsiveContainer,
    Tooltip,
    Bar,
    BarChart,
    CartesianGrid,
    Line,
    LineChart,
    XAxis,
    YAxis,
} from 'recharts';

type DashboardData = {
    totalAccounts: number;
    activeAccounts: number;
    inactiveAccounts: number;
    archivedAccounts: number;
    monthlyRegistrations: { month: string; total: number }[];
    roles: {
        superAdmin: number;
        admin: number;
        hr: number;
        user: number;
    };
};

type Props = {
    userName: string;
};

export default function SuperAdminDashboard({ userName }: Props) {
    const [data, setData] = useState<DashboardData | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [moduleError, setModuleError] = useState('');
    const [moduleLoading, setModuleLoading] = useState(true);
    const requestGeneration = useRef(0);
    const [moduleData, setModuleData] = useState<
        { name: string; metrics: { label: string; count: number | null; available: boolean }[] }[]
    >([]);

    const load = useCallback(() => {
        const generation = ++requestGeneration.current;
        const current = () => generation === requestGeneration.current;
        setLoading(true);
        setModuleLoading(true);
        setError('');
        setModuleError('');

        void axios.get<{ data: DashboardData }>('/super-admin/api/dashboard')
            .then((response) => { if (current()) setData(response.data.data); })
            .catch(() => { if (current()) setError('Unable to refresh account statistics.'); })
            .finally(() => { if (current()) setLoading(false); });

        void axios.get<{
            data: {
                modules: {
                    name: string;
                    metrics: { label: string; count: number | null; available: boolean }[];
                }[];
            };
        }>('/super-admin/api/modules')
            .then((response) => { if (current()) setModuleData(response.data.data.modules); })
            .catch(() => { if (current()) setModuleError('Unable to refresh module statistics.'); })
            .finally(() => { if (current()) setModuleLoading(false); });
    }, []);

    useEffect(() => {
        load();
        return () => { requestGeneration.current += 1; };
    }, [load]);

    const cards = data ? [
        ['Total Accounts', data.totalAccounts],
        ['Active Accounts', data.activeAccounts],
        ['Inactive Accounts', data.inactiveAccounts],
        ['Archived Accounts', data.archivedAccounts],
    ] as const : [];

    const roles = data ? [
        ['Super Admin', data.roles.superAdmin],
        ['Admin', data.roles.admin],
        ['HR', data.roles.hr],
        ['User', data.roles.user],
    ] as const : [];

    const moduleCounts = moduleData.map((module) => ({
        name: module.name,
        count: module.metrics.every(metric =>
            metric.available && metric.count !== null
        )
            ? module.metrics.reduce(
                (sum, metric) => sum + (metric.count ?? 0),
                0,
            )
            : null,
    }));

    const shortcuts = [
        ['User Management', '/super-admin/users', Users, 'Manage account records and access status.'],
        ['Roles & Permissions', '/super-admin/roles', ClipboardCheck, 'Review protected roles and governance permissions.'],
        ['Security Center', '/super-admin/security', ShieldCheck, 'Monitor authentication and security events.'],
        ['Audit Logs', '/super-admin/audit-logs', FileText, 'Trace recorded account and security activity.'],
        ['System Health', '/super-admin/system-health', TrendingUp, 'Check application and service connectivity.'],
        ['System Settings', '/super-admin/system-settings', Settings, 'Review the current configuration.'],
        ['P&D Module Overview', '/super-admin/modules', Network, 'Inspect record counts across six modules.'],
    ] as const;

    return (
        <AuthenticatedLayout
            header={
                <div className="min-w-0">
                    <div className="flex items-center gap-2">
                        <LayoutDashboard className="h-4 w-4 text-amber-500" />
                        <h1 className="truncate text-lg font-bold text-slate-900">
                            Dashboard
                        </h1>
                    </div>
                    <p className="mt-0.5 text-xs text-slate-500">
                        Performance & Development administration
                    </p>
                </div>
            }
        >
            <Head title="Super Admin Dashboard" />

            <div className="app-page app-page-enter space-y-5">
                <section className="rounded-xl border border-slate-200 bg-white p-6">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="flex min-w-0 items-center gap-3">
                            <div className="shrink-0 rounded-xl bg-amber-50 p-3">
                                <ShieldCheck aria-hidden="true" className="h-6 w-6 text-amber-600" />
                            </div>
                            <div>
                                <h2 className="text-lg font-bold text-slate-900">Super Admin Workspace</h2>
                                <p className="text-sm text-slate-500">Welcome, {userName}.</p>
                                <p className="mt-1 text-xs text-slate-500">Account governance and system oversight</p>
                            </div>
                        </div>
                        <button
                            type="button"
                            onClick={load}
                            disabled={loading || moduleLoading}
                            className="inline-flex items-center gap-2 rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 transition hover:border-amber-400 hover:bg-amber-50 disabled:opacity-50"
                        >
                            <RefreshCw aria-hidden="true" className={`h-4 w-4 ${loading || moduleLoading ? 'animate-spin' : ''}`} />
                            {loading || moduleLoading ? 'Refreshing...' : 'Refresh overview'}
                        </button>
                    </div>
                </section>

                {loading && !data && <p role="status" className="text-sm text-slate-500">Loading account statistics...</p>}
                {error && <p role="alert" className="rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">{error} {data ? 'Showing the last successful account response.' : ''}</p>}

                {data && (
                    <>
                        <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            {cards.map(([label, count]) => (
                                <div
                                    key={label}
                                    className="rounded-xl border border-slate-200 bg-white p-5"
                                >
                                    <p className="text-sm text-slate-500">{label}</p>
                                    <p className="mt-2 text-3xl font-bold text-slate-900">
                                        {count.toLocaleString()}
                                    </p>
                                </div>
                            ))}
                        </section>


                        <section className="grid gap-4 xl:grid-cols-2">
                            <div className="min-w-0 rounded-xl border border-slate-200 bg-white p-6">
                                <h3 className="font-bold text-slate-900">
                                    User Distribution
                                </h3>
                                <p className="mt-1 text-xs text-slate-500">
                                    Non-archived accounts by assigned role
                                </p>

                                <div className="mt-5 h-72 w-full">
                                    <ResponsiveContainer width="100%" height="100%">
                                        <PieChart>
                                            <Pie
                                                data={[
                                                    { name: 'Super Admin', value: data.roles.superAdmin },
                                                    { name: 'Admin', value: data.roles.admin },
                                                    { name: 'HR', value: data.roles.hr },
                                                    { name: 'User', value: data.roles.user },
                                                ]}
                                                dataKey="value"
                                                nameKey="name"
                                                cx="50%"
                                                cy="45%"
                                                innerRadius={65}
                                                outerRadius={95}
                                                paddingAngle={3}
                                            >
                                                {['#f59e0b', '#0f172a', '#64748b', '#cbd5e1'].map((color) => (
                                                    <Cell key={color} fill={color} />
                                                ))}
                                            </Pie>
                                            <Tooltip formatter={(value, name) => [
                                                Number(value ?? 0).toLocaleString(),
                                                String(name),
                                            ]} />
                                            <Legend verticalAlign="bottom" />
                                        </PieChart>
                                    </ResponsiveContainer>
                                </div>
                            </div>

                            <div className="min-w-0 rounded-xl border border-slate-200 bg-white p-6">
                                <h3 className="font-bold text-slate-900">
                                    Account Status
                                </h3>
                                <p className="mt-1 text-xs text-slate-500">
                                    Active, inactive, and archived accounts
                                </p>

                                <div className="mt-5 h-72 w-full">
                                    <ResponsiveContainer width="100%" height="100%">
                                        <PieChart>
                                            <Pie
                                                data={[
                                                    { name: 'Active', value: data.activeAccounts },
                                                    { name: 'Inactive', value: data.inactiveAccounts },
                                                    { name: 'Archived', value: data.archivedAccounts },
                                                ]}
                                                dataKey="value"
                                                nameKey="name"
                                                cx="50%"
                                                cy="45%"
                                                outerRadius={95}
                                                label={({ percent }) =>
                                                    `${((percent ?? 0) * 100).toFixed(0)}%`
                                                }
                                            >
                                                {['#16a34a', '#f59e0b', '#94a3b8'].map((color) => (
                                                    <Cell key={color} fill={color} />
                                                ))}
                                            </Pie>
                                            <Tooltip formatter={(value, name) => [
                                                Number(value ?? 0).toLocaleString(),
                                                String(name),
                                            ]} />
                                            <Legend verticalAlign="bottom" />
                                        </PieChart>
                                    </ResponsiveContainer>
                                </div>
                            </div>
                        </section>

                        <section className="rounded-xl border border-slate-200 bg-white p-6">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h3 className="font-bold text-slate-900">Accounts by Role</h3>
                                <Link href="/super-admin/users" className="inline-flex items-center gap-1 text-sm font-semibold text-slate-700 hover:text-amber-700">
                                    Account directory <ArrowRight aria-hidden="true" className="h-4 w-4" />
                                </Link>
                            </div>

                            <div className="mt-4 grid gap-3 sm:grid-cols-4">
                                {roles.map(([label, count]) => (
                                    <div key={label} className="rounded-lg bg-slate-50 p-4">
                                        <p className="text-sm text-slate-500">{label}</p>
                                        <p className="mt-1 text-2xl font-bold text-slate-900">
                                            {count}
                                        </p>
                                    </div>
                                ))}
                            </div>
                        </section>
                    </>
                )}

                <section className="grid gap-4 xl:grid-cols-2">
                        <div className="min-w-0 rounded-xl border border-slate-200 bg-white p-6">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h3 className="font-bold text-slate-900">P&D Module Records</h3>
                                <Link href="/super-admin/modules" className="inline-flex items-center gap-1 text-sm font-semibold text-slate-700 hover:text-amber-700">
                                    Module overview <ArrowRight aria-hidden="true" className="h-4 w-4" />
                                </Link>
                            </div>
                            {moduleError && <p role="alert" className="mt-2 text-sm text-red-700">{moduleError} {moduleData.length > 0 ? 'Showing the last successful response.' : ''}</p>}
                            {moduleLoading && <p role="status" className="mt-2 text-xs text-slate-500">Refreshing module statistics...</p>}
                            <p className="mt-1 text-xs text-slate-500">
                                Combined record counts from three metrics per module.
                                Counts do not measure module performance or health.
                            </p>
                            {moduleCounts.some(module => module.count === null) && (
                                <p className="mt-2 text-xs text-amber-700">
                                    Incomplete statistics: {moduleCounts
                                        .filter(module => module.count === null)
                                        .map(module => module.name)
                                        .join(', ')}.
                                    Unavailable counts are omitted, not treated as zero.
                                </p>
                            )}

                            {moduleCounts.length > 0 ? <div className="mt-5 h-72 w-full">
                                <ResponsiveContainer width="100%" height="100%">
                                    <BarChart data={moduleCounts} margin={{ top: 10, right: 10, left: 0, bottom: 30 }}>
                                        <CartesianGrid strokeDasharray="3 3" />
                                        <XAxis dataKey="name" angle={-30} textAnchor="end" height={65} tick={{ fontSize: 10 }} />
                                        <YAxis allowDecimals={false} />
                                        <Tooltip />
                                        <Bar dataKey="count" name="Records" fill="#f59e0b" radius={[5, 5, 0, 0]} />
                                    </BarChart>
                                </ResponsiveContainer>
                            </div> : !moduleLoading && !moduleError && <p className="mt-5 text-sm text-slate-500">No module statistics returned.</p>}
                        </div>

                        {data && <div className="min-w-0 rounded-xl border border-slate-200 bg-white p-6">
                            <h3 className="font-bold text-slate-900">
                                Account Registrations
                            </h3>
                            <p className="mt-1 text-xs text-slate-500">
                                New accounts over the latest 12 months, based on creation date
                            </p>
                            <div className="mt-5 h-72 w-full">
                                <ResponsiveContainer width="100%" height="100%">
                                    <LineChart data={data.monthlyRegistrations} margin={{ top: 10, right: 15, left: 0, bottom: 10 }}>
                                        <CartesianGrid strokeDasharray="3 3" />
                                        <XAxis dataKey="month" tick={{ fontSize: 11 }} />
                                        <YAxis allowDecimals={false} />
                                        <Tooltip />
                                        <Line
                                            type="monotone"
                                            dataKey="total"
                                            name="New Accounts"
                                            stroke="#f59e0b"
                                            strokeWidth={3}
                                            dot={{ r: 5 }}
                                            activeDot={{ r: 7 }}
                                        />
                                    </LineChart>
                                </ResponsiveContainer>
                            </div>
                        </div>}
                    </section>

                <section className="rounded-xl border border-slate-200 bg-white p-6">
                    <h3 className="font-bold text-slate-900">Quick Access</h3>

                    <div className="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {shortcuts.map(([label, href, Icon, description]) => (
                            <Link
                                key={href}
                                href={href}
                                className="group flex items-start gap-3 rounded-xl border border-slate-200 p-4 text-slate-700 transition hover:border-amber-400 hover:bg-amber-50 focus-visible:outline-2 focus-visible:outline-amber-500"
                            >
                                <div className="shrink-0 rounded-lg bg-amber-50 p-2"><Icon aria-hidden="true" className="h-5 w-5 text-amber-600" /></div>
                                <div className="min-w-0 flex-1">
                                    <p className="text-sm font-semibold text-slate-900">{label}</p>
                                    <p className="mt-1 text-xs leading-relaxed text-slate-500">{description}</p>
                                </div>
                                <ArrowRight aria-hidden="true" className="mt-1 h-4 w-4 shrink-0 text-slate-400 group-hover:text-amber-700" />
                            </Link>
                        ))}
                    </div>
                </section>
            </div>
        </AuthenticatedLayout>
    );
}
