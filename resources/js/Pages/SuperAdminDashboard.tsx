import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link } from '@inertiajs/react';
import axios from 'axios';
import { LayoutDashboard, ShieldCheck } from 'lucide-react';
import { useEffect, useState } from 'react';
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
    const [moduleData, setModuleData] = useState<
        { name: string; metrics: { label: string; count: number | null; available: boolean }[] }[]
    >([]);

    useEffect(() => {
        axios.get<{ data: DashboardData }>('/super-admin/api/dashboard')
            .then((response) => setData(response.data.data))
            .catch(() => setError('Unable to load dashboard statistics.'))
            .finally(() => setLoading(false));
        axios.get<{
            data: {
                modules: {
                    name: string;
                    metrics: { label: string; count: number | null; available: boolean }[];
                }[];
            };
        }>('/super-admin/api/modules')
            .then((response) => setModuleData(response.data.data.modules))
            .catch(() => setError('Unable to load module statistics.'));
    }, []);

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
        ['User Management', '/super-admin/users'],
        ['Roles & Permissions', '/super-admin/roles'],
        ['Security Center', '/super-admin/security'],
        ['Audit Logs', '/super-admin/audit-logs'],
        ['System Health', '/super-admin/system-health'],
        ['System Settings', '/super-admin/system-settings'],
        ['P&D Module Overview', '/super-admin/modules'],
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
                    <div className="flex items-center gap-3">
                        <ShieldCheck className="h-6 w-6 text-amber-500" />
                        <div>
                            <h2 className="text-lg font-bold text-slate-900">
                                Super Admin Workspace
                            </h2>
                            <p className="text-sm text-slate-500">
                                Welcome, {userName}.
                            </p>
                        </div>
                    </div>
                    <p className="mt-4 text-sm text-slate-600">
                        Account governance and system oversight.
                    </p>
                </section>

                {loading && <p className="text-sm text-slate-500">Loading statistics...</p>}
                {error && <p role="alert" className="text-sm text-red-700">{error}</p>}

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
                            <h3 className="font-bold text-slate-900">
                                Accounts by Role
                            </h3>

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

                {data && (
                    <section className="grid gap-4 xl:grid-cols-2">
                        <div className="min-w-0 rounded-xl border border-slate-200 bg-white p-6">
                            <h3 className="font-bold text-slate-900">
                                P&D Module Records
                            </h3>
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

                            <div className="mt-5 h-72 w-full">
                                <ResponsiveContainer width="100%" height="100%">
                                    <BarChart data={moduleCounts} margin={{ top: 10, right: 10, left: 0, bottom: 30 }}>
                                        <CartesianGrid strokeDasharray="3 3" />
                                        <XAxis dataKey="name" angle={-30} textAnchor="end" height={65} tick={{ fontSize: 10 }} />
                                        <YAxis allowDecimals={false} />
                                        <Tooltip />
                                        <Bar dataKey="count" name="Records" fill="#f59e0b" radius={[5, 5, 0, 0]} />
                                    </BarChart>
                                </ResponsiveContainer>
                            </div>
                        </div>

                        <div className="min-w-0 rounded-xl border border-slate-200 bg-white p-6">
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
                        </div>
                    </section>
                )}

                <section className="rounded-xl border border-slate-200 bg-white p-6">
                    <h3 className="font-bold text-slate-900">Quick Access</h3>

                    <div className="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {shortcuts.map(([label, href]) => (
                            <Link
                                key={href}
                                href={href}
                                className="rounded-lg border border-slate-200 px-4 py-3 text-sm font-medium text-slate-700 transition hover:border-amber-400 hover:bg-amber-50"
                            >
                                {label}
                            </Link>
                        ))}
                    </div>
                </section>
            </div>
        </AuthenticatedLayout>
    );
}
